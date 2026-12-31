// Reproduce a printed dashed trajectory, including arrow direction and
// point labels. No physics or answer key is inferred from the pixels.
mod worksheet_trajectory {
    use image::GrayImage;
    use serde_json::{Value, json};
    type Pt = [f64; 2];
    fn distance(a: Pt, b: Pt) -> f64 {
        (a[0] - b[0]).hypot(a[1] - b[1])
    }

    pub(super) struct Mark {
        pub(super) pixels: Vec<(u32, u32)>,
        l: u32,
        r: u32,
        t: u32,
        b: u32,
    }
    impl Mark {
        fn width(&self) -> f64 {
            (self.r - self.l + 1) as f64
        }
        fn height(&self) -> f64 {
            (self.b - self.t + 1) as f64
        }
        fn center(&self) -> Pt {
            [(self.l + self.r) as f64 / 2., (self.t + self.b) as f64 / 2.]
        }
        fn disk(&self) -> Option<(Pt, f64)> {
            let n = self.pixels.len() as f64;
            let radius = (n / std::f64::consts::PI).sqrt();
            if radius < 4. || self.width().max(self.height()) > radius * 2.65 {
                return None;
            }
            let (sx, sy) = self
                .pixels
                .iter()
                .fold((0., 0.), |(a, b), &(x, y)| (a + x as f64, b + y as f64));
            let c = [sx / n, sy / n];
            let outside = self
                .pixels
                .iter()
                .filter(|&&(x, y)| distance(c, [x as f64, y as f64]) > radius * 1.1)
                .count();
            (outside as f64 <= n * 0.04).then_some((c, radius))
        }
        fn edge(&self, y: u32) -> Option<f64> {
            let (sum, n) = self
                .pixels
                .iter()
                .filter(|p| p.1 == y)
                .fold((0., 0.), |(s, n), p| (s + p.0 as f64, n + 1.));
            (n > 0.).then_some(sum / n)
        }
        // Project the mark onto its long axis and measure its two wings.
        // Reject a plain line, reversed launch arrow or ambiguous head.
        fn arrow(&self) -> Option<[Pt; 4]> {
            let a = [self.edge(self.b)?, self.b as f64];
            let b = [self.edge(self.t)?, self.t as f64];
            let len = distance(a, b);
            if b[0] <= a[0] || len < 30. {
                return None;
            }
            let (dx, dy) = ((b[0] - a[0]) / len, (b[1] - a[1]) / len);
            let mut left = (0., 0.);
            let mut right = (0., 0.);
            let mut tip = 0.0_f64;
            let mut shaft = 0;
            for &(u, v) in &self.pixels {
                let (x, y) = (u as f64 - a[0], v as f64 - a[1]);
                let (s, t) = (x * dx + y * dy, y * dx - x * dy);
                if t < left.1 {
                    left = (s, t);
                }
                if t > right.1 {
                    right = (s, t);
                }
                if t.abs() > len * 0.045 {
                    tip = tip.max(s);
                }
                if s < len * 0.42 {
                    if t.abs() > len * 0.042 {
                        return None;
                    }
                    shaft += 1;
                }
            }
            let start = (left.0 + right.0) / 2.;
            let width = right.1 - left.1;
            if shaft == 0
                || left.1 > -width * 0.3
                || right.1 < width * 0.3
                || !(0.10..0.40).contains(&(width / len))
                || (left.0 - right.0).abs() > len * 0.09
                || !(0.43..0.92).contains(&(start / len))
                || tip - start < width * 0.25
            {
                return None;
            }
            let pt = |(s, t): (f64, f64)| [a[0] + s * dx - t * dy, a[1] + s * dy + t * dx];
            Some([
                a,
                pt(left),
                pt(right),
                pt(((tip + width * 0.35).min(len), 0.)),
            ])
        }
        fn dash(&self, vertex: Pt, r: f64) -> Option<[Pt; 2]> {
            let mut a = [self.l as f64, self.b as f64];
            let mut b = [self.r as f64, self.t as f64];
            if self.center()[0] > vertex[0] {
                std::mem::swap(&mut a[1], &mut b[1]);
            }
            let len = distance(a, b);
            if !(0.6 * r..3.8 * r).contains(&len) {
                return None;
            }
            for &(x, y) in &self.pixels {
                let cross = (x as f64 - a[0]) * (b[1] - a[1]) - (y as f64 - a[1]) * (b[0] - a[0]);
                if cross.abs() > len * (r * 0.22 + 0.5) {
                    return None;
                }
            }
            Some([a, b])
        }
    }

    // Trace connected black marks above a separate, light grey ground
    // strip. Every mark must be identified before using an editable copy.
    pub(super) fn marks(im: &GrayImage, top: u32) -> Option<Vec<Mark>> {
        let w = im.width();
        let mut seen = vec![false; (w * top) as usize];
        let mut result = vec![];
        for v in 0..top {
            for u in 0..w {
                if seen[(v * w + u) as usize] || im.get_pixel(u, v)[0] >= 165 {
                    continue;
                }
                let mut stack = vec![(u, v)];
                let mut p = Mark {
                    l: u,
                    t: v,
                    r: u,
                    b: v,
                    pixels: vec![],
                };
                seen[(v * w + u) as usize] = true;
                while let Some((x, y)) = stack.pop() {
                    p.pixels.push((x, y));
                    if p.pixels.len() > 16000 {
                        return None;
                    }
                    p.l = p.l.min(x);
                    p.r = p.r.max(x);
                    p.b = p.b.max(y);
                    for j in y.saturating_sub(1)..=(y + 1).min(top - 1) {
                        for i in x.saturating_sub(1)..=(x + 1).min(w - 1) {
                            let slot = &mut seen[(j * w + i) as usize];
                            if !*slot && im.get_pixel(i, j)[0] < 165 {
                                *slot = true;
                                stack.push((i, j));
                            }
                        }
                    }
                }
                if p.pixels.len() >= 3 {
                    result.push(p);
                }
                if result.len() > 52 {
                    return None;
                }
            }
        }
        result.sort_by_key(|p| p.l);
        Some(result)
    }

    fn ground(im: &GrayImage) -> Option<[u32; 4]> {
        let (w, h) = im.dimensions();
        let mut borders = Vec::new();
        for y in h * 3 / 4..h {
            let mut xs = (0..w).filter(|&x| im.get_pixel(x, y)[0] < 227);
            let Some(l) = xs.next() else {
                continue;
            };
            let r = xs.next_back().unwrap_or(l);
            if r - l > w * 2 / 3 && xs.count() + 3 >= (r - l) as usize {
                borders.push([l, y, r]);
            }
        }
        let [l, t, r] = *borders.first()?;
        let [x, b, z] = *borders.last()?;
        if x.abs_diff(l) > 2 || z.abs_diff(r) > 2 || b - t < 3 || b - t > h / 8 {
            return None;
        }
        for y in t..h {
            for x in 0..w {
                let pixel = im.get_pixel(x, y)[0];
                let inside = (l.saturating_sub(2)..=r + 2).contains(&x) && y <= b + 2;
                if pixel < if inside { 165 } else { 220 } {
                    return None;
                }
            }
        }
        Some([l, t, r, b])
    }

    // A page description is a hypothesis, not a transcription. Match each
    // isolated label to the printed shape, rejecting ambiguous letters.
    fn letter(im: &GrayImage, m: &Mark) -> Option<char> {
        use super::worksheet_box::glyph;
        use std::sync::OnceLock;
        static ALPHABET: OnceLock<Option<Vec<GrayImage>>> = OnceLock::new();
        let alphabet=ALPHABET.get_or_init(||{
            let mut svg=String::from(r#"<svg xmlns="http://www.w3.org/2000/svg" width="1040" height="42"><rect width="1040" height="42" fill="white"/><g font-size="27" font-family="Liberation Sans" text-anchor="middle">"#);
            for (i,c) in ('A'..='Z').enumerate(){
                svg.push_str(&format!(r#"<text x="{}" y="31">{c}</text>"#,20+40*i));
            }
            let png=crate::figures::to_png(&(svg+"</g></svg>"),1.).ok()?;
            let font=image::load_from_memory(&png).ok()?.to_luma8();
            (0..26).map(|i| glyph(&font,(40*i,40*i+39),(0,41))).collect()
        }).as_ref()?;
        let sample = glyph(im, (m.l, m.r), (m.t, m.b))?;
        let mut scores = alphabet
            .iter()
            .zip('A'..='Z')
            .map(|(x, ch)| {
                let error = x
                    .as_raw()
                    .iter()
                    .zip(sample.as_raw())
                    .map(|(a, &b)| a.abs_diff(b) as u32)
                    .sum::<u32>();
                (error / (24 * 16), ch)
            })
            .collect::<Vec<_>>();
        scores.sort_unstable();
        let (score, ch) = scores[0];
        (score < 53 && score + 11 < scores[1].0).then_some(ch)
    }

    pub(super) fn measure(alt: &str, crop: &[u8]) -> Option<Value> {
        let lower = alt.to_ascii_lowercase();
        if !["dash", "arrow", "ground", "point"]
            .iter()
            .all(|v| lower.contains(v))
            || !lower.contains("parabol")
            || lower.contains("downward arrow")
        {
            return None;
        }
        let printed = alt
            .split(|c: char| !c.is_alphanumeric())
            .filter(|s| s.len() == 1 && s.as_bytes()[0].is_ascii_uppercase())
            .collect::<Vec<_>>();
        if printed.len() != 3 {
            return None;
        }
        let im = image::load_from_memory(crop).ok()?.to_luma8();
        let (w, h) = im.dimensions();
        if !(180..=2400).contains(&w) || h < 80 || w < h || w > 5 * h {
            return None;
        }
        let [l, top, right, bottom] = ground(&im)?;
        let marks = marks(&im, top)?;
        let arrow = marks.first()?;
        if arrow.b + 3 < top || arrow.l <= l || arrow.r >= right {
            return None;
        }
        let [base, wing1, wing2, tip] = arrow.arrow()?;
        let dots = marks
            .iter()
            .skip(1)
            .filter_map(|m| m.disk())
            .collect::<Vec<_>>();
        if dots.len() != 3 {
            return None;
        }
        let [(start, r), (peak, r2), (end, r3)] = [dots[0], dots[1], dots[2]];
        if (r - r2).abs() > 0.20 * r
            || (r - r3).abs() > 0.20 * r
            || tip[0] + r >= start[0]
            || tip[1] <= start[1] + r
            || peak[0] - start[0] < 4. * r
            || end[0] - peak[0] < 4. * r
            || start[1] - peak[1] < r
            || end[1] - peak[1] < r
            || peak[1] <= r
        {
            return None;
        }
        let scale = 1040. / w as f64;
        let size = |v: f64| (v * scale * 10.).round() / 10.;
        let at = |[x, y]: Pt| [size(x) + 16., size(y) + 16.];
        let neck = [
            (wing1[0] + wing2[0] + tip[0]) / 3.,
            (wing1[1] + wing2[1] + tip[1]) / 3.,
        ];
        let mut nodes = json!({"origin":at(base),"neck":at(neck),"tip":at(tip),"left":at(wing1),"right":at(wing2),
            "fl":at([l as f64,top as f64]),"fr":at([right as f64,top as f64]),
            "bl":at([l as f64,bottom as f64]),"br":at([right as f64,bottom as f64])});
        let mut segments =
            vec![json!({"from":"origin","to":"neck","width":size(r*0.33).clamp(2.,7.)})];
        let mut points = vec![];
        let mut labels = vec![];
        let mut last = tip;
        let mut counts = [0usize; 4];
        for m in marks.iter().skip(1) {
            if let Some((c, rad)) = m.disk() {
                if distance(c, last) > 5. * r {
                    return None;
                }
                let id = format!("p{}", points.len());
                nodes[&id] = json!(at(c));
                points.push(json!({"node":id,"radius":size(rad),"color":"#000000"}));
                last = c;
                continue;
            }
            let center = m.center();
            if let Some((p, d)) = dots.get(labels.len()) {
                if (center[0] - p[0]).abs() < 1.6 * d
                    && center[1] > p[1] + d
                    && center[1] < p[1] + 6. * d
                    && m.height() >= 1.3 * d
                {
                    let text = letter(&im, m)?.to_string();
                    if text != printed[labels.len()] {
                        return None;
                    }
                    // Geometry labels use a text baseline, not the centre of the ink.
                    let y = (center[1] + m.height() * 0.30).max(p[1] + d + m.height() * 0.97);
                    if y + m.height() * 0.5 >= top as f64 {
                        return None;
                    }
                    labels.push(
                        json!({"at":at([p[0],y]),"text":text,"size":size(m.height()*1.25).round()}),
                    );
                    continue;
                }
            }
            let [a, b] = m.dash(peak, r)?;
            let i = points.len();
            if distance(a, last) > 4. * r
                || a[0] < last[0] - r * 0.4
                || b[0] >= right as f64
                || (i < 2 && b[1] >= last[1])
                || (i >= 2 && b[1] <= last[1])
            {
                return None;
            }
            let reference = if i < 2 { start } else { end };
            for p in [a, b] {
                let y = peak[1]
                    + (reference[1] - peak[1])
                        * ((p[0] - peak[0]) / (reference[0] - peak[0])).powi(2);
                if (y - p[1]).abs() > r * 1.5 + (y - peak[1]) * 0.07 {
                    return None;
                }
            }
            counts[i] += 1;
            let from = format!("d{}a", segments.len());
            let to = format!("d{}b", segments.len());
            nodes[&from] = json!(at(a));
            nodes[&to] = json!(at(b));
            segments.push(json!({"from":from,"to":to,"width":size(r*0.18).clamp(1.6,4.)}));
            last = b;
        }
        if points.len() != 3
            || labels.len() != 3
            || counts.contains(&0)
            || top as f64 - last[1] > r * 3.
            || last[0] < end[0] + 2. * r
        {
            return None;
        }
        let diagram = json!({"nodes":nodes,"segments":segments,"points":points,"labels":labels,
            "paths":[{"kind":"polyline","nodes":["fl","fr","br","bl","fl"],"width":1.5,"color":"#b6b6b6","fill":"#efefef"},
                {"kind":"polyline","nodes":["left","tip","right","left"],"color":"#000000","fill":"#000000","width":1}]});
        Some(
            json!({"width":1072,"height":size(h as f64).round()as u32+32,"font":"Sans","diagram":diagram.to_string()}),
        )
    }
}
