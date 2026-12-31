// Preserve the incidence of a printed angle diagram. Page vector data
// only proposes marks. Every mark must agree with the confirmed crop,
// and every visible pixel must be explained before skipping a redraw.
mod printed_angles {
    use serde_json::{Value, json};
    use std::f64::consts::{PI, TAU};
    type Pt = [f64; 2];
    type Path = (String, Vec<Pt>);
    type Word = (String, Pt, Pt);
    type Page = ([u32; 2], Vec<Path>, Vec<Word>);

    #[derive(Clone, Copy, PartialEq)]
    pub(super) enum Task {
        Pair,
        Measure,
        Variable,
        Missing,
    }
    pub(super) fn task(stem: &str) -> Option<Task> {
        let s = stem.trim().trim_end_matches('.');
        if s.starts_with("name the relationship:")
            && s.contains("vertical")
            && s.contains("adjacent")
        {
            Some(Task::Pair)
        } else if s == "find the measure of angle b" {
            Some(Task::Measure)
        } else if s == "find the value of x" {
            Some(Task::Variable)
        } else if s == "[source task not visible on this page. review before using this question.]"
        {
            // Reproduce only the picture. Do not supply a direction or
            // resolve the mandatory missing-task review.
            Some(Task::Missing)
        } else {
            None
        }
    }

    fn diff(a: Pt, b: Pt) -> Pt {
        [a[0] - b[0], a[1] - b[1]]
    }
    fn step(a: Pt, d: Pt, t: f64) -> Pt {
        [a[0] + d[0] * t, a[1] + d[1] * t]
    }
    fn len(a: Pt) -> f64 {
        a[0].hypot(a[1])
    }
    fn dist(a: Pt, b: Pt) -> f64 {
        len(diff(a, b))
    }
    fn unit(a: Pt) -> Pt {
        [a[0] / len(a), a[1] / len(a)]
    }
    fn dot(a: Pt, b: Pt) -> f64 {
        a[0] * b[0] + a[1] * b[1]
    }
    fn cross(a: Pt, b: Pt) -> f64 {
        a[0] * b[1] - a[1] * b[0]
    }
    fn turn(a: Pt, b: Pt) -> f64 {
        cross(a, b).atan2(dot(a, b)).rem_euclid(TAU)
    }
    fn near(a: Pt, b: Pt) -> bool {
        dist(a, b) < 1.25
    }
    fn round(a: f64) -> f64 {
        (a * 100.).round() / 100.
    }

    struct Ink {
        w: usize,
        h: usize,
        // 1 black, 2 red, 0 blank. Mark matched pixels independently so
        // shared corners can be checked by both adjoining segments.
        pixels: Vec<u8>,
        seen: Vec<bool>,
    }
    impl Ink {
        fn new(crop: &[u8], w: usize, h: usize, field: bool) -> Option<Self> {
            let img = image::load_from_memory(crop).ok()?.to_rgb8();
            if img.dimensions() != (w as u32, h as u32) {
                return None;
            }
            let mut pixels = vec![];
            for p in img.pixels() {
                let [r, g, b] = p.0;
                pixels.push(if r.min(g).min(b) > 180 {
                    0
                // At the intersection with a black ray, the same
                // red stroke can be much darker than on white paper.
                } else if (field && b.saturating_sub(g) >= 15 && g.abs_diff(r) < 12)
                    || (!field && r.saturating_sub(g) >= 15 && g.abs_diff(b) < 12) {
                    2
                } else if r.max(g).max(b) - r.min(g).min(b) < 15 {
                    1
                } else {
                    return None;
                });
            }
            Some(Self {
                w,
                h,
                pixels,
                seen: vec![false; w * h],
            })
        }
        fn cover(&mut self, lo: Pt, hi: Pt, color: u8) -> usize {
            let mut n = 0;
            for y in (lo[1].ceil() as usize)..=(hi[1] as usize).min(self.h - 1) {
                for x in (lo[0].ceil() as usize)..=(hi[0] as usize).min(self.w - 1) {
                    let i = y * self.w + x;
                    if self.pixels[i] == color {
                        self.seen[i] = true;
                        n += 1;
                    }
                }
            }
            n
        }
        fn blank(&self, lo: Pt, hi: Pt) -> bool {
            for y in (lo[1].floor() as usize)..=(hi[1].ceil() as usize).min(self.h - 1) {
                for x in (lo[0].floor() as usize)..=(hi[0].ceil() as usize).min(self.w - 1) {
                    if self.pixels[y * self.w + x] != 0 {
                        return false;
                    }
                }
            }
            true
        }
        fn stroke(&mut self, a: Pt, b: Pt, color: u8) -> Option<()> {
            let n = dist(a, b).ceil() as usize;
            if n == 0 || n > 1300 {
                return None;
            }
            for i in 0..=n {
                let p = step(a, diff(b, a), i as f64 / n as f64);
                if self.cover(diff(p, [1.65; 2]), step(p, [1.; 2], 1.65), color) == 0 {
                    return None;
                }
            }
            Some(())
        }
    }
    #[derive(Clone, Copy)]
    struct Line {
        ends: [Pt; 2],
        arrows: [bool; 2],
    }
    impl Line {
        fn passes(&self, p: Pt) -> bool {
            let [a, b] = self.ends;
            let d = unit(diff(b, a));
            let v = diff(p, a);
            cross(d, v).abs() < 1.25 && (-1.25..=dist(a, b) + 1.25).contains(&dot(d, v))
        }
        fn intersect(&self, other: &Line) -> Option<Pt> {
            let [a, b] = self.ends;
            let [c, d] = other.ends;
            let u = unit(diff(b, a));
            let v = unit(diff(d, c));
            let det = cross(u, v);
            if det.abs() < 0.2 {
                return None;
            }
            let p = step(a, u, cross(diff(c, a), v) / det);
            (self.passes(p) && other.passes(p)).then_some(p)
        }
    }
    // Resolve a unique shared vertex with at least three rays. Other
    // edges may only connect two endpoints already in this diagram.
    fn center(lines: &[Line]) -> Option<Pt> {
        let mut o = None;
        for (i, line) in lines.iter().enumerate() {
            for other in &lines[..i] {
                let Some(p) = line.intersect(other) else {
                    continue;
                };
                let mut tips = vec![];
                for l in lines.iter().filter(|l| l.passes(p)) {
                    for a in l.ends {
                        if !near(p, a) {
                            tips.push(a);
                        }
                    }
                }
                if tips.len() < 3
                    || lines.iter().any(|l| {
                        !l.passes(p) && l.ends.iter().any(|&a| !tips.iter().any(|&b| near(a, b)))
                    })
                {
                    continue;
                }
                if let Some(q) = o {
                    if !near(p, q) {
                        return None;
                    }
                } else {
                    o = Some(p);
                }
            }
        }
        o
    }

    // A filled six-point outline at exactly one line end, pointing
    // away from the shaft. Reject a diagonal tick, dart or stray wedge.
    fn arrow(lines: &mut [Line], p: &[Pt], ink: &mut Ink) -> Option<()> {
        let mut found = None;
        let tip = p[0];
        for (i, line) in lines.iter().enumerate() {
            for j in 0..2 {
                let end = line.ends[j];
                let d = unit(diff(line.ends[1 - j], end));
                if dist(end, tip) > 4.0 || dot(diff(end, tip), d) < 0.5 {
                    continue;
                }
                let axis = diff(p[3], tip);
                if cross(d, axis).abs() > 1.3 || !(4.0..=13.0).contains(&dot(axis, d)) {
                    return None;
                }
                let side = |k: usize| cross(d, diff(p[k], tip));
                if side(2) * side(4) > -3.0
                    || side(1) * side(5) >= 0.0
                    || (1..6).any(|k| {
                        let a = dot(diff(p[k], tip), d);
                        !(2.0..=20.0).contains(&a) || side(k).abs() > 8.0
                    })
                    || found.replace((i, j)).is_some()
                {
                    return None;
                }
            }
        }
        let (i, j) = found?;
        if lines[i].arrows[j] {
            return None;
        }
        for k in 0..6 {
            ink.stroke(p[k], p[(k + 1) % 6], 1)?;
        }
        // The outline encloses solid ink. Its narrow interior must also
        // be covered, including on a larger print scale.
        for k in 1..5 {
            ink.stroke(tip, p[k], 1)?;
        }
        // The three acute joins have mitered tips beyond the polygon.
        for k in [0, 2, 4] {
            ink.cover(diff(p[k], [2.9; 2]), step(p[k], [1.; 2], 2.9), 1);
        }
        lines[i].arrows[j] = true;
        Some(())
    }
    struct Ray {
        id: String,
        tip: Pt,
        dir: Pt,
    }
    struct Sketch {
        o: Pt,
        scale: f64,
        tips: Vec<Ray>,
        g: Value,
    }
    impl Sketch {
        fn ray(&self, p: Pt) -> Option<&Ray> {
            let v = diff(p, self.o);
            let mut it = self
                .tips
                .iter()
                .filter(|r| dot(r.dir, v) > 3. && cross(r.dir, v).abs() < 1.5);
            let result = it.next()?;
            it.next().is_none().then_some(result)
        }
        fn square(&mut self, marks: &[[Pt; 2]]) -> Option<()> {
            if marks.is_empty() {
                return Some(());
            }
            let [[a, c], [b, d]] = marks else {
                return None;
            };
            let u = diff(*a, self.o);
            let v = diff(*b, self.o);
            if !near(*c, *d)
                || !near(step(*a, v, 1.), *c)
                || (len(u) - len(v)).abs() > 1.25
                || !(7.0..=32.).contains(&len(u))
                || dot(unit(u), unit(v)).abs() > 0.07
            {
                return None;
            }
            let from = self.ray(*a)?;
            let to = self.ray(*b)?;
            if dot(from.dir, to.dir).abs() > 0.035 {
                return None;
            }
            let angle = json!({"vertex":"O","from":from.id,"to":to.id,"right":true,"color":"#ff0000",
                              "radius":round(len(u)*self.scale)});
            self.g["angles"].as_array_mut()?.push(angle);
            Some(())
        }
        // Check the entire cubic against the ring, including its direction
        // and total sweep. A marker cannot turn into a supplementary arc.
        fn curve(&mut self, path: &[Pt], ink: &mut Ink) -> Option<()> {
            if path.is_empty() {
                return Some(());
            }
            let start = path[0];
            let r = dist(start, self.o);
            if !(7.0..=50.).contains(&r) {
                return None;
            }
            let mut sweep = 0.;
            let mut prev = start;
            for c in path.windows(4).step_by(3) {
                for i in 1..=20 {
                    let t = i as f64 / 20.;
                    let f = |a: Pt, b: Pt| step(a, diff(b, a), t);
                    let p = f(
                        f(f(c[0], c[1]), f(c[1], c[2])),
                        f(f(c[1], c[2]), f(c[2], c[3])),
                    );
                    let u = diff(prev, self.o);
                    let v = diff(p, self.o);
                    let angle = cross(u, v).atan2(dot(u, v));
                    if (len(v) - r).abs() > 1.8 || angle * sweep < 0. {
                        return None;
                    }
                    ink.stroke(prev, p, 1)?;
                    sweep += angle;
                    prev = p;
                }
            }
            let from = self.ray(start)?;
            let to = self.ray(prev)?;
            if from.id == to.id
                || sweep.abs() < 0.2
                || sweep.abs() > TAU - 0.2
                || (sweep.abs() - PI).abs() < 0.06
            {
                return None;
            }
            let a = json!({"vertex":"O","from":from.id,"to":to.id,"arcs":1,"reflex":sweep.abs()>PI,"radius":round(r*self.scale)});
            self.g["angles"].as_array_mut()?.push(a);
            Some(())
        }
        fn labels(&mut self, words: Vec<Word>) -> Option<()> {
            let mut taken = vec![];
            for (text, a, b) in words {
                let v = diff(step(a, diff(b, a), 0.5), self.o);
                if len(v) < 6.
                    || self
                        .tips
                        .iter()
                        .any(|r| dot(r.dir, v) > 0. && cross(r.dir, v).abs() < 2.5)
                {
                    return None;
                }
                let cmp = |a: f64, b: f64| a.total_cmp(&b);
                let from = self
                    .tips
                    .iter()
                    .min_by(|a, b| cmp(turn(a.dir, v), turn(b.dir, v)))?;
                let to = self
                    .tips
                    .iter()
                    .min_by(|a, b| cmp(turn(v, a.dir), turn(v, b.dir)))?;
                let sector = turn(from.dir, to.dir);
                if sector < 0.18 || (sector - PI).abs() < 0.04 || taken.contains(&from.id) {
                    return None;
                }
                taken.push(from.id.clone());
                let label = json!({"vertex":"O","from":from.id,"to":to.id,"arcs":0,"reflex":sector>PI,
                    "label":text,"label_size":if text.contains('x'){16}else{20},
                    "label_radius":round((len(v)*self.scale).max(30.0))});
                self.g["angles"].as_array_mut()?.push(label);
            }
            Some(())
        }
    }
    fn drawing(lines: &[Line], w: usize, h: usize) -> Option<Sketch> {
        let o = center(lines)?;
        let scale = 400. / w.max(h) as f64;
        let xy = |p: Pt| p.map(|x| round(x * scale + 58.));
        let mut g = json!({"nodes":{"O":xy(o)},"lines":[],"segments":[],"angles":[]});
        let mut tips = Vec::<Ray>::new();
        let arrows = |a: [bool; 2]| match a {
            [false, false] => "none",
            [true, false] => "start",
            [false, true] => "end",
            [true, true] => "both",
        };
        for (i, line) in lines.iter().enumerate().filter(|(_, l)| l.passes(o)) {
            let [a, b] = line.ends;
            let name = format!("T{i}");
            let id = format!("axis{i}");
            if near(a, o) || near(b, o) {
                let k = if near(a, o) { 1 } else { 0 };
                if line.arrows[1 - k] {
                    return None;
                }
                let tip = line.ends[k];
                g["nodes"][&name] = json!(xy(tip));
                g["segments"]
                    .as_array_mut()?
                    .push(json!({"from":"O","to":name,"width":2,
                    "arrows":arrows([false,line.arrows[k]])}));
                tips.push(Ray {
                    id: name,
                    tip,
                    dir: unit(diff(tip, o)),
                });
            } else {
                if dist(o, a).min(dist(o, b)) < 9. {
                    return None;
                }
                g["nodes"][&name] = json!(xy(b));
                g["lines"].as_array_mut()?.push(json!({"id":id,"through":"O","toward":name,
                    "forward":round(dist(o,b)*scale),"back":round(dist(o,a)*scale),"width":2,"arrows":arrows(line.arrows)}));
                let dir = unit(diff(b, o));
                tips.push(Ray {
                    id: format!("{id}:forward"),
                    tip: b,
                    dir,
                });
                tips.push(Ray {
                    id: format!("{id}:back"),
                    tip: a,
                    dir: [-dir[0], -dir[1]],
                });
            }
        }
        if !(3..=6).contains(&tips.len())
            || tips
                .iter()
                .enumerate()
                .any(|(i, a)| tips[..i].iter().any(|b| dot(a.dir, b.dir) > 0.994))
        {
            return None;
        }
        for l in lines.iter().filter(|l| !l.passes(o)) {
            let endpoint = |p| tips.iter().find(|r| near(p, r.tip));
            if l.arrows != [false, false] {
                return None;
            }
            g["segments"]
                .as_array_mut()?
                .push(json!({"from":endpoint(l.ends[0])?.id,
                "to":endpoint(l.ends[1])?.id,"width":2}));
        }
        Some(Sketch { o, scale, tips, g })
    }
    include!("worksheet-field.rs");

    fn crop_paths(
        field: bool,
        data: &str,
        [pw, ph]: [u32; 2],
        [x, y, r, b]: [u32; 4],
        crop: &[u8],
    ) -> Option<(Ink, Vec<Word>, Vec<Path>)> {
        if data.len() > 64000
            || pw.max(ph) != 1800
            || x >= r
            || y >= b
            || r > pw
            || b > ph
            || !(60..=900).contains(&(r - x))
            || !(60..=900).contains(&(b - y))
        {
            return None;
        }
        let ([cw, ch], paths, words): Page = serde_json::from_str(data).ok()?;
        if cw.max(ch) != 2000 || (cw * 9).abs_diff(pw * 10) > 15 || (ch * 9).abs_diff(ph * 10) > 15
        {
            return None;
        }
        let w = (r - x) as usize;
        let h = (b - y) as usize;
        let mut ink = Ink::new(crop, w, h, field)?;
        let point = |p: Pt| [p[0] * 0.9 - x as f64 - 0.5, p[1] * 0.9 - y as f64 - 0.5];
        // Exclude whole marks outside. Defer a partially visible mark
        // to normal redraw, even if the missing portion is only a tip.
        let inside = |p: &[Pt]| -> Option<bool> {
            if p.is_empty() || p.iter().flatten().any(|n| n.abs() > 2100.) {
                return None;
            }
            for (i, max) in [w as f64, h as f64].into_iter().enumerate() {
                if p.iter().all(|v| v[i] < -1.) || p.iter().all(|v| v[i] > max) {
                    return Some(false);
                }
            }
            if p.iter().any(|v| {
                v[0] < 0.75 || v[0] > w as f64 - 1.75 || v[1] < 0.75 || v[1] > h as f64 - 1.75
            }) {
                return None;
            }
            Some(true)
        };
        let mut labels = vec![];
        for (text, a, b) in words {
            let a = point(a);
            let b = point(b);
            // A neighboring problem number can have its last advance
            // at the boundary. No ink may enter the crop unaccounted for.
            if text == "!"
                && ((a[0] < 0. && b[0] <= 2.)
                    || (a[1] < 0. && b[1] <= 2.)
                    || (a[0] >= w as f64 - 3. && b[0] >= w as f64)
                    || (a[1] >= h as f64 - 3. && b[1] >= h as f64))
                && ink.blank(a, b)
            {
                continue;
            }
            if !inside(&[a, b])? {
                continue;
            }
            if text.is_empty()
                || text.chars().count() > 16
                || text.chars().any(|c| !(if field { "0123456789xyπ−-" } else { "0123456789abx+-() °" }).contains(c))
                || !(4.0..=165.0).contains(&(b[0] - a[0]))
                || !(9.0..=35.0).contains(&(b[1] - a[1]))
                || ink.cover(diff(a, [1.5; 2]), step(b, [1.; 2], 1.5), 1) < (if field { 5 } else { 8 }) * text.chars().count()
            {
                return None;
            }
            labels.push((text, a, b));
        }
        let mut kept = vec![];
        for (kind, points) in paths {
            let p = points.into_iter().map(point).collect::<Vec<_>>();
            if inside(&p)? {
                kept.push((kind, p));
            }
        }
        Some((ink, labels, kept))
    }

    pub(super) fn measure(
        task: Task,
        data: &str,
        size: [u32; 2],
        rect: [u32; 4],
        crop: &[u8],
    ) -> Option<Value> {
        let (mut ink, labels, paths) = crop_paths(false, data, size, rect, crop)?;
        let (w, h) = (ink.w, ink.h);
        let count = |s: &str| labels.iter().filter(|l| l.0 == s).count();
        let degrees = labels.iter().filter(|l| l.0.ends_with('°')).count();
        let expressions = labels.iter().filter(|l| l.0.contains('x')).count();
        let n = labels.len();
        let appropriate = match task {
            Task::Pair => n == 2 && count("a") == 1 && count("b") == 1,
            Task::Measure | Task::Missing => {
                count("b") == 1 && expressions == 0 && degrees + 1 == n
            }
            Task::Variable => degrees == n && expressions == 1,
        };
        if !(2..=3).contains(&n) || !appropriate {
            return None;
        }
        let (mut lines, mut arrows, mut marks, mut curve) = (vec![], vec![], vec![], vec![]);
        for (kind, p) in paths {
            match (kind.as_str(), p.as_slice()) {
                ("line", [a, b]) if dist(*a, *b) > 25. && lines.len() < 5 => {
                    ink.stroke(*a, *b, 1)?;
                    lines.push(Line {
                        ends: [*a, *b],
                        arrows: [false; 2],
                    });
                }
                ("arrow", _) if p.len() == 6 && arrows.len() < 6 => arrows.push(p),
                ("mark", [a, b]) if marks.len() < 2 => {
                    ink.stroke(*a, *b, 2)?;
                    marks.push([*a, *b]);
                }
                ("curve", _) if curve.is_empty() && matches!(p.len(), 4 | 7 | 10 | 13) => curve = p,
                _ => return None,
            }
        }
        for p in arrows {
            arrow(&mut lines, &p, &mut ink)?;
        }
        let mut sketch = drawing(&lines, w, h)?;
        sketch.square(&marks)?;
        sketch.curve(&curve, &mut ink)?;
        sketch.labels(labels)?;
        if ink
            .pixels
            .iter()
            .zip(ink.seen)
            .any(|(p, seen)| *p != 0 && !seen)
        {
            return None;
        }
        Some(json!({"diagram":sketch.g.to_string(),"font":"Sans",
            "width":(w as f64*sketch.scale+116.).ceil(),"height":(h as f64*sketch.scale+116.).ceil()}))
    }
}
