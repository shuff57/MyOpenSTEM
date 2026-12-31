// Rebuild simple, unshaded three-set Venn diagrams only when the
// measured regions and the two source readings account for all the ink.
mod worksheet_venn {
    use super::{
        worksheet_box::{digits, glyph},
        worksheet_trajectory::marks,
    };
    use image::GrayImage;
    use serde_json::{Value, json};
    type Point = [f64; 2];
    fn distance(a: Point, b: Point) -> f64 {
        (a[0] - b[0]).hypot(a[1] - b[1])
    }
    fn nearest(q: Point, r: f64, c: &[Point; 3]) -> (usize, f64) {
        c.iter()
            .enumerate()
            .map(|(i, &p)| (i, distance(q, p) - r))
            .min_by(|a, b| a.1.abs().total_cmp(&b.1.abs()))
            .unwrap()
    }
    // For three circles of the same radius the outermost point in any
    // direction lies one radius from the extreme centre in that direction.
    // Cluster those estimates. Then fit every pixel to its nearest ring.
    fn rings(pixels: &[(u32, u32)]) -> Option<([Point; 3], f64)> {
        let pts: Vec<_> = pixels.iter().map(|&(x, y)| [x as f64, y as f64]).collect();
        let extent = |d: usize| {
            pts.iter().map(|p| p[d]).fold(0., f64::max)
                - pts.iter().map(|p| p[d]).fold(f64::MAX, f64::min)
        };
        let mut r = (extent(0) + extent(1)) * 0.145;
        if !(46.0..170.0).contains(&r) {
            return None;
        }
        let mut groups = Vec::<(Point, f64)>::new();
        for i in 0..72 {
            let (s, c) = (i as f64 * std::f64::consts::TAU / 72.).sin_cos();
            let dot = |p: &Point| p[0] * c + p[1] * s;
            let p = pts.iter().max_by(|a, b| dot(a).total_cmp(&dot(b)))?;
            let center = [p[0] - r * c, p[1] - r * s];
            if let Some((q, n)) = groups
                .iter_mut()
                .find(|(q, _)| distance(*q, center) < r * 0.36)
            {
                for k in 0..2 {
                    q[k] = (q[k] * *n + center[k]) / (*n + 1.);
                }
                *n += 1.;
            } else {
                groups.push((center, 1.));
                if groups.len() > 3 {
                    return None;
                }
            }
        }
        if groups.len() != 3 || groups.iter().any(|p| p.1 < 9.) {
            return None;
        }
        let mut centers = [groups[0].0, groups[1].0, groups[2].0];
        for _ in 0..6 {
            let mut delta = [[0., 0.]; 3];
            let mut count = [0.; 3];
            let mut total = 0.;
            for &p in &pts {
                let (i, err) = nearest(p, r, &centers);
                if err.abs() > 0.28 * r {
                    return None;
                }
                for k in 0..2 {
                    delta[i][k] += 2. * err * (p[k] - centers[i][k]) / (r + err);
                }
                total += err;
                count[i] += 1.;
            }
            for i in 0..3 {
                if count[i] < r * 3. {
                    return None;
                }
                for k in 0..2 {
                    centers[i][k] += delta[i][k] / count[i];
                }
            }
            r += total / pts.len() as f64;
        }
        let mut arcs = [[false; 120]; 3];
        for &p in &pts {
            let (i, err) = nearest(p, r, &centers);
            if err.abs() > r * 0.016 + 1. {
                return None;
            }
            let phase = (p[1] - centers[i][1]).atan2(p[0] - centers[i][0]) / std::f64::consts::TAU;
            arcs[i][((phase + 1.) * 120.) as usize % 120] = true;
        }
        if arcs.iter().any(|ring| ring.iter().any(|v| !v)) {
            return None;
        }
        Some((centers, r))
    }

    type Bounds = [u32; 4];
    fn mid(b: Bounds) -> Point {
        [(b[0] + b[2]) as f64 / 2., (b[1] + b[3]) as f64 / 2.]
    }
    fn rows(im: &GrayImage) -> Option<([Point; 3], f64, Vec<Bounds>)> {
        let mut parts = marks(im, im.height())?;
        parts.sort_by_key(|x| x.pixels.len());
        let (c, r) = rings(&parts.pop()?.pixels)?;
        let mut blocks = vec![];
        for p in parts {
            let mut b = [im.width(), im.height(), 0, 0];
            for (x, y) in p.pixels {
                b = [b[0].min(x), b[1].min(y), b[2].max(x), b[3].max(y)];
            }
            blocks.push(b);
        }
        // Merge adjoining glyphs on the same line. The separated dot of
        // an i or j belongs to its stem. No words are discarded.
        let mut labels = Vec::<Bounds>::new();
        blocks.sort_by_key(|b| b[0]);
        for b in blocks {
            if let Some(a) = labels
                .iter_mut()
                .find(|a| b[0] <= a[2] + (r / 8.) as u32 && b[1] <= a[3] + 3 && a[1] <= b[3] + 3)
            {
                a[1] = a[1].min(b[1]);
                a[2] = a[2].max(b[2]);
                a[3] = a[3].max(b[3]);
            } else {
                labels.push(b);
            }
        }
        if labels.len() != 11 {
            return None;
        }
        labels.sort_by_key(|b| b[1]);
        Some((c, r, labels))
    }
    fn score(a: &GrayImage, b: &GrayImage) -> f64 {
        a.as_raw()
            .iter()
            .zip(b.as_raw())
            .map(|(x, y)| x.abs_diff(*y) as u32)
            .sum::<u32>() as f64
            / (255. * 24. * 16.)
    }
    fn number(actual: &GrayImage, span: f64) -> Option<usize> {
        // Some fonts omit the foot on a one. Require both the upright
        // shaft and the top-left flag before accepting this narrow type.
        if (0.30..0.48).contains(&span) {
            let ink = |x, y| actual.get_pixel(x, y)[0] >= 128;
            if (15..23).any(|x| (6..14).all(|y| ink(x, y)))
                && (1..6).any(|y| (0..8).any(|x| ink(x, y)))
                && (7..14).all(|y| (0..9).all(|x| !ink(x, y)))
            {
                return Some(1);
            }
            return None;
        }
        if !(0.48..=0.84).contains(&span) {
            return None;
        }
        let (low, samples) = digits(1)?;
        let mut rank: Vec<_> = samples
            .iter()
            .enumerate()
            .map(|(i, gs)| (low + i, score(actual, &gs[0]).min(score(actual, &gs[1]))))
            .collect();
        rank.sort_by(|a, b| a.1.total_cmp(&b.1));
        if rank[0].1 > 0.275 || rank[1].1 - rank[0].1 < 0.045 {
            return None;
        }
        Some(rank[0].0)
    }
    fn lettering(name: &str, bold: bool) -> Option<(GrayImage, f64)> {
        if name.is_empty()
            || name.len() > 48
            || !name.bytes().all(|b| b.is_ascii_alphabetic() || b == b' ')
        {
            return None;
        }
        let weight = if bold { "bold" } else { "normal" };
        let svg = format!(
            r#"<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="48"><rect width="1200" height="48" fill="white"/><text x="2" y="32" font-family="Liberation Sans" font-weight="{weight}" font-size="24">{name}</text></svg>"#
        );
        let im = image::load_from_memory(&crate::figures::to_png(&svg, 1.).ok()?)
            .ok()?
            .to_luma8();
        let mut b = [im.width(), im.height(), 0, 0];
        for (x, y, p) in im.enumerate_pixels() {
            if p[0] < 165 {
                b = [b[0].min(x), b[1].min(y), b[2].max(x), b[3].max(y)];
            }
        }
        let g = glyph(&im, (0, im.width() - 1), (0, im.height() - 1))?;
        Some((g, (b[2] - b[0] + 1) as f64 / (b[3] - b[1] + 1) as f64))
    }
    // Small areas of flat shading can be significant even when the
    // number of non-white pixels is low. Allow antialiasing at edges.
    fn shaded(im: &GrayImage) -> bool {
        for y in (0..=im.height() - 8).step_by(4) {
            for x in (0..=im.width() - 8).step_by(4) {
                if (y..y + 8)
                    .all(|j| (x..x + 8).all(|i| (165..246).contains(&im.get_pixel(i, j)[0])))
                {
                    return true;
                }
            }
        }
        false
    }

    pub(super) fn measure(alt: &str, crop: &[u8], stages: &Value) -> Option<Value> {
        let (title, rest) = alt
            .strip_prefix("Venn diagram titled ")?
            .split_once(" with three overlapping circles label")?;
        let rest = rest
            .strip_prefix("ed ")
            .or_else(|| rest.strip_prefix("led "))?;
        let (names, extra) = rest.split_once(", with ")?;
        if !matches!(
            extra.trim_end_matches('.'),
            "a number in each region" | "a count in each region"
        ) {
            return None;
        }
        let (first, third) = names.rsplit_once(" and ")?;
        let (a, b) = first.trim_end_matches(',').split_once(", ")?;
        let texts = [title, a, b, third];
        let shapes = texts
            .iter()
            .enumerate()
            .map(|(i, t)| lettering(t, i == 0))
            .collect::<Option<Vec<_>>>()?;
        let image = image::load_from_memory(crop).ok()?;
        if !(200..=900).contains(&image.width()) || !(200..=900).contains(&image.height()) {
            return None;
        }
        let im = image.to_luma8();
        // A shaded region or a coloured legend can change the problem.
        if image
            .to_rgba8()
            .pixels()
            .filter(|p| p[3] != 255 || p[0].abs_diff(p[1]) > 40 || p[0].abs_diff(p[2]) > 40)
            .count() as u32
            > im.width() * im.height() / 100
            || im.pixels().filter(|p| (175..236).contains(&p[0])).count() as u32
                > im.width() * im.height() / 20
            || shaded(&im)
        {
            return None;
        }
        let (c, r, blocks) = rows(&im)?;
        let c = c.map(|a| a.map(|x| (x * 10.).round() / 10.));
        let r = (r * 10.).round() / 10.;
        let mut used = [false; 4];
        let mut regions = [false; 8];
        let mut totals = Vec::new();
        let mut out = vec![];
        for (j, &b) in blocks.iter().enumerate() {
            let h = (b[3] - b[1] + 1) as f64;
            let ratio = (b[2] - b[0] + 1) as f64 / h;
            if !(0.106..0.31).contains(&(h / r)) {
                return None;
            }
            let center = mid(b);
            let region = |p: Point| {
                c.iter().enumerate().fold(0, |v, (i, &k)| {
                    v | if distance(p, k) < r { 1 << i } else { 0 }
                })
            };
            let k: usize = region(center);
            let g = glyph(&im, (b[0], b[2]), (b[1], b[3]))?;
            let size = (h * if j == 0 { 1.02 } else { 1.23 }).round();
            let mut item = json!({"size":size,"at":[center[0],(center[1]+size*0.34).round()]});
            if k == 0 {
                let mut ids = vec![];
                for (i, (target, aspect)) in shapes.iter().enumerate() {
                    if (j == 0) == (i == 0) && (ratio / aspect - 1.).abs() < 0.21 {
                        ids.push((i, score(&g, target)));
                    }
                }
                ids.sort_by(|a, b| a.1.total_cmp(&b.1));
                let &(id, loss) = ids.first()?;
                if used[id]
                    || loss > if id == 0 { 0.11 } else { 0.22 }
                    || ids.get(1).is_some_and(|other| other.1 - loss < 0.040)
                {
                    return None;
                }
                used[id] = true;
                item["text"] = json!(texts[id]);
                if j == 0 {
                    item["weight"] = json!("bold");
                }
            } else {
                if regions[k] {
                    return None;
                }
                for x in b[0]..=b[2] {
                    for y in b[1]..=b[3] {
                        let p = [x as f64, y as f64];
                        if im.get_pixel(x, y)[0] < 165
                            && (region(p) != k || nearest(p, r, &c).1.abs() < 1.5)
                        {
                            return None;
                        }
                    }
                }
                regions[k] = true;
                let n = if ratio > 0.94 {
                    let gap: Vec<_> = (b[0]..=b[2])
                        .filter(|&x| (b[1]..=b[3]).all(|y| im.get_pixel(x, y)[0] >= 165))
                        .collect();
                    let x = *gap.first()?;
                    let right = *gap.last()? + 1;
                    if right - x != gap.len() as u32 {
                        return None;
                    }
                    let a = number(
                        &glyph(&im, (b[0], x - 1), (b[1], b[3]))?,
                        (x - b[0]) as f64 / h,
                    )?;
                    let b = number(
                        &glyph(&im, (right, b[2]), (b[1], b[3]))?,
                        (b[2] + 1 - right) as f64 / h,
                    )?;
                    if a == 0 {
                        return None;
                    }
                    10 * a + b
                } else {
                    number(&g, ratio)?
                };
                totals.push(n);
                item["text"] = json!(n.to_string());
            }
            out.push(item);
        }
        if !used.into_iter().all(|v| v) || !regions[1..].iter().all(|&v| v) {
            return None;
        }
        if stages.as_array()?.len() != 1 || stages[0]["replies"].as_array()?.len() != 1 {
            return None;
        }
        let figures = stages.pointer("/0/replies/0/result/figures")?.as_array()?;
        if figures.len() != 1
            || figures[0]["complete"] != true
            || !figures[0]["problems"].as_array()?.is_empty()
            || figures[0]
                .pointer("/boundary_evidence/outer_ink/status")?
                .as_str()?
                != "included"
        {
            return None;
        }
        let ink = figures[0]
            .pointer("/boundary_evidence/outer_ink/evidence")?
            .as_str()?;
        if !texts[1..].iter().all(|name| ink.contains(name)) {
            return None;
        }
        let mut seen = ink
            .split(|c: char| !c.is_ascii_digit())
            .filter(|p| !p.is_empty())
            .map(|p| p.parse::<usize>().ok())
            .collect::<Option<Vec<_>>>()?;
        seen.sort();
        totals.sort();
        if seen != totals {
            return None;
        }
        let rings = ["A", "B", "C"].map(|key| json!({"center":key,"rx":r,"ry":r}));
        let d = json!({"ellipses":rings,"labels":out,"nodes":{"A":c[0],"B":c[1],"C":c[2]}});
        Some(json!({"width":im.width(),"height":im.height(),"diagram":d.to_string(),"font":"Sans"}))
    }
}
