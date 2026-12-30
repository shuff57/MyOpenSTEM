// A horizontal box plot on its own number line. No question text or
// answer options enter the measurement. Require an independent reading
// of the printed labels, all ticks, and each of the five vertical marks.
mod worksheet_box {
    use image::{GrayImage, imageops};
    use serde_json::{Value, json};
    use std::sync::OnceLock;
    type Span = (u32, u32); // inclusive pixel indices
    fn width((a, b): Span) -> u32 {
        b - a + 1
    }
    fn mid((a, b): Span) -> f64 {
        (a + b) as f64 / 2.0
    }
    fn runs(
        range: std::ops::RangeInclusive<u32>,
        gap: u32,
        mut on: impl FnMut(u32) -> bool,
    ) -> Vec<Span> {
        let mut out = Vec::<Span>::new();
        for x in range.filter(|x| on(*x)) {
            if let Some(last) = out.last_mut().filter(|last| x - last.1 <= gap + 1) {
                last.1 = x;
            } else {
                out.push((x, x));
            }
        }
        out
    }
    fn ink(im: &GrayImage, x: u32, y: u32) -> bool {
        im.get_pixel(x, y)[0] < 165
    }
    fn vertical(im: &GrayImage, x: u32, y: Span) -> u32 {
        runs(y.0..=y.1, 0, |v| ink(im, x, v))
            .into_iter()
            .map(width)
            .max()
            .unwrap_or(0)
    }
    pub(super) fn glyph(im: &GrayImage, x: Span, y: Span) -> Option<GrayImage> {
        let cols = runs(x.0..=x.1, 0, |u| (y.0..=y.1).any(|v| ink(im, u, v)));
        let rows = runs(y.0..=y.1, 0, |v| (x.0..=x.1).any(|u| ink(im, u, v)));
        let xs = (cols.first()?.0, cols.last()?.1);
        let ys = (rows.first()?.0, rows.last()?.1);
        let mask = GrayImage::from_fn(width(xs), width(ys), |u, v| {
            image::Luma([if ink(im, xs.0 + u, ys.0 + v) { 255 } else { 0 }])
        });
        Some(imageops::resize(
            &mask,
            24,
            16,
            imageops::FilterType::Triangle,
        ))
    }

    // Render only the number lengths on this axis. Test both leading
    // and centred alignment since a fractional pixel changes the ink of
    // a narrow digit. Compare whole runs, including touching digits.
    type Glyphs = [GrayImage; 2];
    pub(super) fn digits(length: usize) -> Option<(usize, &'static [Glyphs])> {
        static ATLAS: [OnceLock<Option<Vec<Glyphs>>>; 3] = [const { OnceLock::new() }; 3];
        let (low, high): (usize, usize) = match length {
            1 => (0, 10),
            2 => (10, 100),
            3 => (100, 1000),
            _ => return None,
        };
        let samples=ATLAS[length-1].get_or_init(|| {
            let count=high-low;
            let height=62*count.div_ceil(32usize);
            let mut svg=format!(r##"<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="{height}"><rect width="1600" height="{height}" fill="white"/><g font-size="22" font-family="Liberation Sans" fill="black">"##);
            let origin=|i:usize|((50*(i%32)) as u32,(62*(i/32))as u32);
            for i in 0..count {
                let (x,y)=origin(i);
                let n=low+i;
                svg.push_str(&format!(r#"<text x="{}" y="{}">{n}</text><text x="{}" y="{}" text-anchor="middle">{n}</text>"#,x+2,y+24,x+25,y+55));
            }
            let png=crate::figures::to_png(&(svg+"</g></svg>"),1.).ok()?;
            let img=image::load_from_memory(&png).ok()?.to_luma8();
            (0..count).map(|i|{
                let (x,y)=origin(i);
                Some([glyph(&img,(x,x+49),(y,y+30))?,glyph(&img,(x,x+49),(y+31,y+61))?])
            }).collect()
        }).as_deref()?;
        Some((low, samples))
    }

    fn labels(im: &GrayImage, band: Span, ticks: &[f64], alt: &str) -> Option<(u32, u32, usize)> {
        let num = runs(0..=im.width() - 1, (width(band) / 3).max(4), |u| {
            (band.0..=band.1).any(|v| ink(im, u, v))
        });
        if !(4..=24).contains(&num.len()) || !(9..=39).contains(&width(band)) {
            return None;
        }
        let index = |x: f64| ticks.iter().position(|p| (p - x).abs() < 4.);
        let stride = index(mid(num[1]))?;
        if !matches!(stride, 1..=5 | 10)
            || ticks.iter().step_by(stride).count() != num.len()
            || num
                .iter()
                .enumerate()
                .any(|(i, &s)| index(mid(s)) != Some(i * stride))
        {
            return None;
        }
        let alt = alt.to_ascii_lowercase();
        let description = alt.strip_prefix("box-and-whisker plot ")?;
        if !alt.contains("number line")
            || !alt.contains("label")
            || !description
                .chars()
                .all(|c| c.is_ascii_alphanumeric() || matches!(c, ' ' | ','))
        {
            return None;
        }
        let values = alt
            .split(|c: char| !c.is_ascii_digit())
            .filter(|v| !v.is_empty())
            .map(|n| n.parse::<u32>().ok())
            .collect::<Option<Vec<_>>>()?;
        if values.len() < 3 || values.iter().any(|n| *n > 999) {
            return None;
        }
        let first = values[0];
        let step = if values.len() == 3 && alt.contains("step") {
            if first + (num.len() as u32 - 1) * values[2] != values[1] {
                return None;
            }
            values[2]
        } else {
            if values.len() != num.len()
                || values[1] <= first
                || !values
                    .windows(2)
                    .all(|p| p[1] == p[0] + (values[1] - first))
            {
                return None;
            }
            values[1] - first
        };
        if step == 0
            || step % stride as u32 != 0
            || first + step * (num.len() as u32 - 1) > 999
            || (alt.contains("unit tick") && step != stride as u32)
        {
            return None;
        }
        // A consistent alignment must explain the entire row. Do not
        // change templates from one character to the next to force a fit.
        let mut totals = [0.; 2];
        for (i, x) in num.into_iter().enumerate() {
            let expected = first as usize + i * step as usize;
            let chars = expected.to_string().len();
            let aspect = width(x) as f64 / width(band) as f64 / chars as f64;
            if !(0.31..=1.03).contains(&aspect) {
                return None;
            }
            let label = glyph(im, x, band)?;
            let cost = |other: &GrayImage| {
                label
                    .as_raw()
                    .iter()
                    .zip(other.as_raw())
                    .map(|(a, b)| a.abs_diff(*b) as u32)
                    .sum::<u32>() as f64
                    / (24. * 16. * 255.)
            };
            let (low, samples) = digits(chars)?;
            for (alignment, total) in totals.iter_mut().enumerate() {
                let score = cost(&samples[expected - low][alignment]);
                let next = samples
                    .iter()
                    .enumerate()
                    .filter(|(j, _)| *j + low != expected)
                    .map(|(_, pair)| cost(&pair[alignment]))
                    .fold(1.0, f64::min);
                if score > 0.26 || score + 0.003 >= next {
                    *total = f64::INFINITY;
                }
                *total += score;
            }
            if totals.iter().all(|v| !v.is_finite()) {
                return None;
            }
        }
        let max_cost = 0.22 * ticks.iter().step_by(stride).count() as f64;
        if totals.iter().all(|&t| t > max_cost) {
            return None;
        }
        Some((first, step / stride as u32, stride))
    }
    fn plot(im: &GrayImage, y: Span) -> Option<[f64; 5]> {
        let h = width(y);
        let columns = runs(0..=im.width() - 1, 0, |x| {
            vertical(im, x, y) >= (h / 10).max(5)
        });
        let bars: [Span; 5] = columns.try_into().ok()?;
        if bars.iter().any(|&r| width(r) > 6) || bars.windows(2).any(|v| v[1].0 - v[0].1 < 6) {
            return None;
        }
        // The central three lines span the box. The two short caps
        // must be centred on, and joined by, the whiskers.
        let mut ranges = vec![];
        for (i, &(lo, hi)) in bars.iter().enumerate() {
            let rows = runs(y.0..=y.1, 0, |v| (lo..=hi).any(|x| ink(im, x, v)));
            let &[s] = rows.as_slice() else {
                return None;
            };
            if (mid(s) - mid(y)).abs() > 2.0
                || if i == 0 || i == 4 {
                    width(s) * 4 > h * 3
                } else {
                    width(s) + 3 < h
                }
            {
                return None;
            }
            ranges.push(s);
        }
        if width(ranges[0]).abs_diff(width(ranges[4])) > 3 {
            return None;
        }
        let xs = bars.map(mid);
        for x in 0..im.width() {
            let mut expected = [false; 3];
            let mut seen = [false; 3];
            let u = x as f64;
            let inside = u >= xs[1] && u <= xs[3];
            if u > xs[0] && u < xs[4] {
                expected = if inside {
                    [true, false, true]
                } else {
                    [false, true, false]
                };
            }
            for v in y.0..=y.1 {
                if !ink(im, x, v) {
                    continue;
                }
                let mut fits = false;
                for (i, k) in [y.0 as f64, mid(y), y.1 as f64].into_iter().enumerate() {
                    if (v as f64 - k).abs() <= 2.5 && expected[i] {
                        seen[i] = true;
                        fits = true;
                    }
                }
                if !fits && !xs.iter().any(|p| (p - u).abs() < 2.5) {
                    return None;
                }
            }
            if expected != seen && !xs.iter().any(|p| (p - u).abs() <= 2.5) {
                return None;
            }
        }
        Some(xs)
    }

    fn axis(im: &GrayImage, y: Span) -> Option<(Vec<f64>, bool)> {
        let h = width(y);
        let top = y.0;
        let bottom = y.1;
        let cols = runs(0..=im.width() - 1, 0, |x| vertical(im, x, y) * 4 >= h * 3);
        if !(4..=65).contains(&cols.len()) || cols.iter().any(|&s| width(s) > 5) {
            return None;
        }
        let ticks = cols.into_iter().map(mid).collect::<Vec<_>>();
        let first = *ticks.first()?;
        let last = *ticks.last()?;
        let step = (last - first) / (ticks.len() - 1) as f64;
        if step < 8.
            || ticks
                .iter()
                .enumerate()
                .any(|(i, x)| (*x - first - step * i as f64).abs() > 1.8)
        {
            return None;
        }
        let axis = runs(top..=bottom, 0, |r| {
            (0..im.width()).filter(|&x| ink(im, x, r)).count() * 4 > im.width() as usize * 3
        });
        let &[bar] = axis.as_slice() else {
            return None;
        };
        if width(bar) > 5 {
            return None;
        }
        let left = (0..im.width()).find(|&x| vertical(im, x, bar) > 0)?;
        let right = (0..im.width()).rfind(|&x| vertical(im, x, bar) > 0)?;
        if left < 2 || right + 2 >= im.width() || left as f64 >= first || right as f64 <= last {
            return None;
        }
        let mut tips = [0; 2];
        for x in 0..im.width() {
            if x >= left && x <= right && vertical(im, x, bar) == 0 {
                return None;
            }
            if ticks.iter().any(|p| (*p - x as f64).abs() <= 2.) {
                continue;
            }
            for r in top..=bottom {
                if !ink(im, x, r) || (r as f64 - mid(bar)).abs() <= 2. {
                    continue;
                }
                if x < left || x > right {
                    return None;
                }
                let (i, d) = if (x as f64) < first {
                    (0, x - left)
                } else if x as f64 > last {
                    (1, right - x)
                } else {
                    return None;
                };
                if d > 20 || (r as f64 - mid(bar)).abs() > d as f64 * 0.7 + 1. {
                    return None;
                }
                tips[i] += 1;
            }
        }
        let heads = tips.iter().all(|v| *v >= 5);
        if !heads && tips != [0, 0] {
            return None;
        }
        Some((ticks, heads))
    }
    pub(super) fn measure(alt: &str, crop: &[u8]) -> Option<(&'static str, Value)> {
        let image = image::load_from_memory(crop).ok()?;
        let (w, h) = (image.width(), image.height());
        if w < 220 || w > 1200 || h < 72 || h > 500 || w < 2 * h || alt.len() > 512 {
            return None;
        }
        let im = image.to_luma8();
        let bands = runs(0..=h - 1, 1, |y| (0..w).any(|x| ink(&im, x, y)));
        let &[box_y, tick_y, digit_y] = bands.as_slice() else {
            return None;
        };
        if box_y.0 < 2
            || digit_y.1 + 2 >= h
            || width(box_y) < 16
            || width(tick_y) < 7
            || width(tick_y) > 40
        {
            return None;
        }
        let xs = plot(&im, box_y)?;
        let (ticks, heads) = axis(&im, tick_y)?;
        let (first, step, stride) = labels(&im, digit_y, &ticks, alt)?;
        let last = first + step * (ticks.len() as u32 - 1);
        if last > 1000 {
            return None;
        }
        // Each mark must align unambiguously to a tick or halfway
        // between consecutive ticks. Never force an arbitrary estimate.
        let gap = (ticks.last()? - ticks[0]) / (ticks.len() - 1) as f64;
        let mut values = vec![];
        for p in xs {
            let k = ((p - ticks[0]) / gap * 2.).round();
            if k < 0. || k > 2. * (ticks.len() - 1) as f64 {
                return None;
            }
            // Use the two actual tick centres so a one-pixel raster
            // shift in a long row doesn't accumulate across the scale.
            let half = k as usize;
            let position = (ticks[half / 2] + ticks[half.div_ceil(2)]) / 2.;
            if (position - p).abs() > (gap * 0.18).min(2.4) {
                return None;
            }
            values.push(first as f64 + k * step as f64 / 2.);
        }
        if values.windows(2).any(|v| v[0] >= v[1]) {
            return None;
        }
        let numbers = match stride {
            1 => "Every tick",
            2 => "Every 2nd tick",
            4 => "Every 4th tick",
            5 => "Every 5th tick",
            10 => "Every 10th tick",
            3 => return every_third(first, last, step, &values, heads),
            _ => return None,
        };
        let end = if heads { "Triangle arrow" } else { "None" };
        let summary = values
            .iter()
            .map(|v| v.to_string())
            .collect::<Vec<_>>()
            .join(", ");
        Some((
            "box-plot",
            json!({"data":"","summary":summary,"auto":false,"axis_min":first,"axis_max":last,
            "axis_step":step,"numbers":numbers,"left_end":end,"right_end":end,"caps":true,
            "min_lab":"None","q1_lab":"None","med_lab":"None","q3_lab":"None","max_lab":"None",
            "values":false,"title_mode":"None","axis_title_mode":"None"}),
        ))
    }

    // The box-plot editor has no every-third-tick option. Preserve
    // the printed spacing using the editable geometry renderer.
    fn every_third(
        first: u32,
        last: u32,
        step: u32,
        values: &[f64],
        heads: bool,
    ) -> Option<(&'static str, Value)> {
        let count = (last - first) / step;
        if !(9..=24).contains(&count) {
            return None;
        }
        let x = |v: f64| 70. + 540. * (v - first as f64) / (last - first) as f64;
        let mut nodes = json!({});
        let mut segments = vec![];
        let mut labels = vec![];
        let mut line = |a: [f64; 2], b: [f64; 2], arrows: bool| {
            let left = format!("a{}", segments.len());
            let right = format!("b{}", segments.len());
            nodes[&left] = json!(a);
            nodes[&right] = json!(b);
            segments.push(json!({"from":left,"to":right,"arrows":if arrows{"both"}else{"none"}}));
        };
        line([38., 156.], [642., 156.], heads);
        for i in 0..=count {
            let n = first + i * step;
            let u = x(n as f64);
            line([u, 146.], [u, 166.], false);
            if i % 3 == 0 {
                labels.push(json!({"at":[u,186.],"text":n.to_string(),"size":20.}));
            }
        }
        let &[min, q1, median, q3, max] = values else {
            return None;
        };
        for u in [min, max] {
            line([x(u), 66.], [x(u), 104.], false);
        }
        for u in [q1, median, q3] {
            line([x(u), 45.], [x(u), 125.], false);
        }
        for y in [45., 125.] {
            line([x(q1), y], [x(q3), y], false);
        }
        line([x(min), 85.], [x(q1), 85.], false);
        line([x(q3), 85.], [x(max), 85.], false);
        let diagram = json!({"nodes":nodes,"segments":segments,"labels":labels});
        Some((
            "geometry-diagram",
            json!({"diagram":diagram.to_string(),"font":"Sans","width":680,"height":224}),
        ))
    }
}
