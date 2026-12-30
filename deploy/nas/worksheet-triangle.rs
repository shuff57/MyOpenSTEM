// One confirmed PDF crop. Never solve from the shape. Keep normal
// redraw whenever the printed geometry or the evidence is incomplete.
pub(super) fn geometry(
    items: &[SourceItem],
    index: usize,
    q: &mut Question,
    review: Option<&SourceBoxReviewTrace>,
    crop: &[u8],
    cfg: &AiCfg,
    page_no: usize,
) -> Option<super::FigureImportTrace> {
    if crate::env_var("VERSHION_WORKSHEET_REFERENCES").as_deref() != Ok("1") {
        return None;
    }
    let stem = q.stem.to_ascii_lowercase();
    let direction = (stem.contains("differential equation")
        || stem.contains("slope field") || stem.contains("direction field"))
        && crate::env_var_os("VERSHION_WORKSHEET_DIRECTIONS").is_some();
    // An optional calculator sketch does not change the printed field.
    // Keep the normal drawing path for required student constructions.
    let needs_drawing = |s: &str| {
        if direction {
            drawing_task(&s.to_ascii_lowercase().replace(
                "you may use a graphing calculator to sketch the solution on the provided graph.", ""))
        } else {
            drawing_task(s)
        }
    };
    // In a selector about a printed box plot, "plot" is a noun. Keep
    // rejecting drawing verbs elsewhere in that same stem.
    let box_plot = matches!(q.kind, Kind::Mc { .. })
        && (stem.contains("box-and-whisker plot") || stem.contains("box plot"));
    let drawing = if box_plot {
        drawing_task(
            &stem
                .replace("box-and-whisker plot", "figure")
                .replace("box plot", "figure"),
        )
    } else {
        needs_drawing(&stem)
    };
    if drawing {
        return None;
    }
    if let Some(trace) = printed_exports::recover(items, index, q, review, crop, cfg, page_no) {
        return Some(trace);
    }
    let rays = printed_angles::task(&stem);
    let panel = worksheet_panel::candidate(q);
    let sets = stem.contains("diagram") || stem.contains("venn");
    let trajectory = stem.contains("point")
        && (stem.contains("projectile") || stem.contains("parabol"))
        && (stem.contains("velocity") || stem.contains("acceleration"));
    let angles = match &q.kind {
        Kind::Short { sample } if direction && sample.trim().is_empty() => None,
        Kind::Multipart { parts }
            if parts.len() == 2 && stem.contains("triangle") && stem.contains("angle")
                && parts.iter().all(|p| {
                    matches!(&p.kind, crate::model::PartKind::Short { sample } if sample.trim().is_empty())
                        && !drawing_task(&p.stem)
                }) => Some([parts[0].stem.as_str(), parts[1].stem.as_str()]),
        Kind::Short { sample } if sample.trim().is_empty() && stem.contains("trigonometric ratio")
            && ["sin ", "cos ", "tan "].iter().any(|s| stem.contains(s)) => None,
        Kind::Short { sample } if sample.trim().is_empty() && rays.is_some() => None,
        Kind::Mc { .. } if panel => None,
        Kind::Mc { answers } if (box_plot || trajectory || sets) && (2..=8).contains(&answers.len()) &&
            answers.iter().all(|a| !a.correct && a.image.is_none() && a.figure.is_none() && !a.text.trim().is_empty()) => None,
        _ => return None,
    };
    let review = review?;
    let (source, alt) = confirmed_picture(
        items,
        index,
        &review.confirmed_indices,
        &review.original_boxes,
        rays == Some(printed_angles::Task::Missing),
    )?;
    if !review.applied
        || !review.declared_complete
        || !review.issues_after.is_empty()
        || review.error.is_some()
        || cached(crop, q, source, cfg)
        || source
            .directions
            .as_ref()
            .is_some_and(|d| needs_drawing(&d.text))
    {
        return None;
    }
    let page = crate::store::pending_crop_source(&q.id)?;
    if page.crop != q.image.as_ref()?.file {
        return None;
    }
    let size = [page.page.width, page.page.height];
    let (id, params, note) = if direction && matches!(q.kind, Kind::Short { .. }) {
        let alt = alt.to_ascii_lowercase();
        if !(alt.contains("slope field") || alt.contains("direction field"))
            || review.stages.len() != 1 {
            return None;
        }
        let paths = crate::env_var("VERSHION_WORKSHEET_DIRECTIONS").ok()?;
        (
            "direction-field",
            printed_angles::field(&paths, size, page.rect, crop)?,
            "Editable directions measured from printed strokes and axis labels. Source and answer checks still apply.",
        )
    } else if panel {
        let params =
            worksheet_panel::params(alt, source.label.as_deref()?, size, page.rect, page_no)?;
        (
            "geometry-diagram",
            params,
            "Editable printed choices. Source and answer checks still apply.",
        )
    } else if trajectory && matches!(q.kind, Kind::Mc { .. }) {
        (
            "geometry-diagram",
            worksheet_trajectory::measure(alt, crop)?,
            "Editable path from measured marks and printed labels. Source and answer checks still apply.",
        )
    } else if box_plot {
        let (id, params) = worksheet_box::measure(alt, crop)?;
        (
            id,
            params,
            "Editable box plot from measured marks and printed tick labels. Source and answer checks still apply.",
        )
    } else if sets && matches!(q.kind, Kind::Mc { .. }) {
        if !alt.starts_with("Venn diagram ") || review.stages.len() != 1 {
            return None;
        }
        let scope = serde_json::to_value(&review.stages).ok()?;
        (
            "geometry-diagram",
            worksheet_venn::measure(alt, crop, &scope)?,
            "Editable sets from measured rings and checked labels. Source and answer checks still apply.",
        )
    } else if let Some(task) = rays {
        let paths = crate::env_var(&format!("VERSHION_WORKSHEET_ANGLE_PATHS_{page_no}")).ok()?;
        let params = printed_angles::measure(task, &paths, size, page.rect, crop)?;
        (
            "geometry-diagram",
            params,
            "Editable angles from printed rays and marks. Source and answer checks still apply.",
        )
    } else {
        let words = crate::env_var(&format!("VERSHION_WORKSHEET_TRIANGLE_LABELS_{page_no}"))
            .ok()
            .or_else(|| {
                (page_no == 1)
                    .then(|| crate::env_var("VERSHION_WORKSHEET_TRIANGLE_LABELS").ok())
                    .flatten()
            })?;
        let params = match angles {
            Some(parts) => triangles::measure(alt, parts, &words, size, page.rect, crop),
            None => triangles::ratio(alt, &words, size, page.rect, crop),
        }?;
        (
            "geometry-diagram",
            params,
            "Editable triangle from measured sides and printed labels. Source and answer checks still apply.",
        )
    };
    let (spec, png) = std::panic::catch_unwind(|| crate::figure_agent::render_png(id, &params))
        .ok()?
        .ok()?;
    attach(q, index, spec, &png, note)
}

fn attach(
    q: &mut Question,
    index: usize,
    spec: crate::model::FigureSpec,
    png: &[u8],
    note: &str,
) -> Option<super::FigureImportTrace> {
    let img = crate::store::put_image(png).ok()?;
    let original = q.image.replace(img)?;
    crate::store::note_pending_original(&q.id, original);
    q.figure = Some(spec.clone());
    Some(super::FigureImportTrace {
        executions: vec![],
        question_index: index,
        choice: None,
        sees: None,
        steps: vec![],
        spec: Some(spec),
        review: None,
        accepted: true,
        note: note.into(),
        error: None,
        failure: None,
    })
}

mod triangles {
    use image::GrayImage;
    use serde_json::{Value, json};

    type Pt = [f64; 2];
    fn sub(a: Pt, b: Pt) -> Pt {
        [a[0] - b[0], a[1] - b[1]]
    }
    fn along(a: Pt, b: Pt, t: f64) -> Pt {
        [a[0] + t * b[0], a[1] + t * b[1]]
    }
    fn dot(a: Pt, b: Pt) -> f64 {
        a[0] * b[0] + a[1] * b[1]
    }
    fn normal(a: Pt) -> Pt {
        [-a[1], a[0]]
    }
    fn len(a: Pt) -> f64 {
        a[0].hypot(a[1])
    }
    fn unit(a: Pt) -> Pt {
        let l = len(a);
        [a[0] / l, a[1] / l]
    }

    // A single unknown expression, with the sign and offset printed.
    // No unparsed text can enter an editable label.
    fn expression(text: &str) -> Option<(String, Option<char>)> {
        let raw = text.strip_suffix(['°', '⁰'])?.replace('−', "-");
        let natural = |s: &str| {
            s.bytes().all(|v| v.is_ascii_digit())
                && !s.starts_with('0')
                && s.parse::<u16>().is_ok_and(|v| (1..180).contains(&v))
        };
        if natural(&raw) {
            return Some((format!("{raw}°"), None));
        }
        let pos = raw.find(|c: char| c.is_ascii_lowercase())?;
        let (prefix, tail) = raw.split_at(pos);
        if !prefix.is_empty() && (!natural(prefix) || prefix.len() > 2) {
            return None;
        }
        let variable = tail.chars().next()?;
        let shift = tail[1..].strip_prefix(['+', '-'])?;
        if !natural(shift) {
            return None;
        }
        Some((format!("{}°", raw.replace('-', "−")), Some(variable)))
    }

    // Preserve the exercise number and accept inline math around the
    // label alone or around the label and equals sign. A bare capital
    // letter is not an angle and extra arithmetic is not a field name.
    fn blank(stem: &str) -> Option<(Option<&str>, char)> {
        let input = stem.trim().strip_suffix("___")?.trim_end();
        let (number, input) = match input.split_once(char::is_whitespace) {
            Some((prefix, tail)) if prefix.ends_with(['.', ')']) => {
                let n = &prefix[..prefix.len() - 1];
                if n.is_empty() || !n.bytes().all(|v| v.is_ascii_digit()) {
                    return None;
                }
                (Some(n), tail.trim_start())
            }
            _ => (None, input),
        };
        fn math(s: &str) -> Option<&str> {
            s.strip_prefix('$')
                .and_then(|s| s.strip_suffix('$'))
                .or_else(|| s.strip_prefix(r"\(")?.strip_suffix(r"\)"))
                .map(str::trim)
        }
        let (name, latex) = if let Some(equation) = math(input) {
            (equation.strip_suffix('=')?.trim_end(), true)
        } else {
            let label = input.strip_suffix('=')?.trim_end();
            match math(label) {
                Some(symbol) => (symbol, true),
                None => (label, false),
            }
        };
        let symbol = if name.len() == 1 && name.as_bytes()[0].is_ascii_lowercase() {
            name
        } else {
            let vertex = if latex {
                name.strip_prefix(r"\angle ")?.trim_start()
            } else {
                name.strip_prefix('∠')?
            };
            if vertex.len() != 1 || !vertex.as_bytes()[0].is_ascii_uppercase() {
                return None;
            }
            vertex
        };
        Some((number, symbol.as_bytes()[0] as char))
    }

    // A caption may list the measures without assigning them to vertices.
    // The printed blanks identify the variable and its vertex. Both orders
    // of the other two givens must be checked against the actual crop.
    fn unassigned(
        caption: &str,
        right: bool,
        target: usize,
        variable: char,
    ) -> Option<Vec<[String; 3]>> {
        let (pair, last) = caption.rsplit_once(" and ")?;
        let pair = pair.strip_suffix(',').unwrap_or(pair);
        let values = if right {
            vec![pair, last]
        } else {
            let (a, b) = pair.split_once(", ")?;
            vec![a, b, last]
        };
        let mut labels = [String::new(), String::new(), String::new()];
        let mut given = vec![];
        if right {
            given.push("right".to_string());
        }
        for text in values {
            let (label, x) = expression(text)?;
            match x {
                Some(x) if x == variable && labels[target].is_empty() => labels[target] = label,
                Some(_) => return None,
                None => given.push(label),
            }
        }
        let [a, b] = given.try_into().ok()?;
        let (i, j) = ((target + 1) % 3, (target + 2) % 3);
        labels[i] = a;
        labels[j] = b;
        let mut choices = vec![labels.clone()];
        if labels[i] != labels[j] {
            labels.swap(i, j);
            choices.push(labels);
        }
        Some(choices)
    }

    // A named measure must remain at its named vertex, even if the
    // caption lists the vertices in a different order from the PDF.
    fn angles(alt: &str, parts: [&str; 2]) -> Option<([char; 3], Vec<[String; 3]>, char)> {
        let (heading, caption) = alt
            .trim()
            .strip_suffix('.')
            .unwrap_or(alt.trim())
            .split_once(" with ")?;
        let (names, right) = match heading.strip_prefix("Right triangle ") {
            Some(names) => (names, true),
            None => (heading.strip_prefix("Triangle ")?, false),
        };
        if names.len() != 3 || !names.bytes().all(|c| c.is_ascii_uppercase()) {
            return None;
        }
        let names = [0, 1, 2].map(|i| names.as_bytes()[i] as char);
        let (first_id, a) = blank(parts[0])?;
        let (second_id, b) = blank(parts[1])?;
        let (x, vertex) = if a.is_ascii_lowercase() {
            (a, b)
        } else {
            (b, a)
        };
        let target = names.iter().position(|&v| v == vertex)?;
        if first_id != second_id
            || !x.is_ascii_lowercase()
            || names
                .iter()
                .enumerate()
                .any(|(i, v)| names[..i].contains(v))
        {
            return None;
        }
        if let Some(list) = caption
            .strip_prefix("angles labelled ")
            .or_else(|| caption.strip_prefix("angles labeled "))
        {
            return Some((names, unassigned(list, right, target, x)?, x));
        }
        let (pair, last) = caption.rsplit_once(" and ")?;
        let (first, second) = pair.strip_suffix(',').unwrap_or(pair).split_once(", ")?;
        let mut labels = [String::new(), String::new(), String::new()];
        let mut unknown = None;
        let mut square = false;
        for phrase in [first, second, last] {
            // Transcriptions may describe the angle instead of its mark.
            // In either case strokes() must find the square at that vertex.
            let mark = phrase.strip_prefix("a ").unwrap_or(phrase);
            let (name, value, variable) = if let Some(name) = mark
                .strip_prefix("right angle ")
                .or_else(|| mark.strip_prefix("right-angle "))
                .and_then(|tail| {
                    tail.strip_prefix("mark at ")
                        .or_else(|| tail.strip_prefix("marked at "))
                        .or_else(|| tail.strip_prefix("at "))
                }) {
                if square {
                    return None;
                }
                square = true;
                (name, "right".to_owned(), None)
            } else {
                let phrase = phrase.strip_prefix("angle ")?;
                let (name, text) = phrase
                    .split_once(" labeled ")
                    .or_else(|| phrase.split_once(" labelled "))
                    .or_else(|| phrase.split_once(" = "))?;
                let (label, variable) = expression(text)?;
                (name, label, variable)
            };
            if name.len() != 1 {
                return None;
            }
            let at = names.iter().position(|v| Some(*v) == name.chars().next())?;
            if !labels[at].is_empty() {
                return None;
            }
            labels[at] = value;
            if let Some(x) = variable {
                if unknown.is_some() {
                    return None;
                }
                unknown = Some((x, name));
            }
        }
        if right && !square {
            return None;
        }
        let (letter, name) = unknown?;
        if letter != x || name.chars().next()? != vertex {
            return None;
        }
        Some((names, vec![labels], x))
    }

    // Separate the outline (including a joined square) from the text.
    // Only handle small, clean monochrome line drawings.
    fn split_ink(img: GrayImage, small: bool) -> Option<(Vec<Pt>, Vec<Pt>)> {
        let (w, h) = img.dimensions();
        let mut bits = img.into_raw();
        let mut outline = Vec::new();
        let mut other = Vec::new();
        for start in 0..bits.len() {
            if bits[start] >= 155 {
                continue;
            }
            let mut todo = vec![start];
            bits[start] = 255;
            let mut points = Vec::new();
            while let Some(pos) = todo.pop() {
                let (x, y) = (pos as u32 % w, pos as u32 / w);
                if x < 2 || y < 2 || x + 2 >= w || y + 2 >= h {
                    return None;
                }
                points.push([x as f64, y as f64]);
                if points.len() > 20000 {
                    return None;
                }
                for yy in y - 1..=y + 1 {
                    for xx in x - 1..=x + 1 {
                        let i = (yy * w + xx) as usize;
                        if bits[i] < 155 {
                            bits[i] = 255;
                            todo.push(i);
                        }
                    }
                }
            }
            if points.len() > outline.len() {
                std::mem::swap(&mut points, &mut outline);
            }
            other.append(&mut points);
            if other.len() > 6000 {
                return None;
            }
        }
        let min = if small { 200 } else { 300 };
        (outline.len() >= min && other.len() >= 50).then_some((outline, other))
    }

    // Fit each side through the middle of its stroke, away from vertex
    // joins and right-angle marks. Intersections recover the three nodes.
    fn fit(ink: &[Pt], a: Pt, b: Pt, small: bool) -> Option<(Pt, Pt)> {
        let distance = len(sub(b, a));
        if distance < if small { 34.0 } else { 60.0 } {
            return None;
        }
        let u = unit(sub(b, a));
        let v = normal(u);
        let (mut n, mut s, mut t, mut ss, mut st) = (0.0, 0.0, 0.0, 0.0, 0.0);
        for &p in ink {
            let (x, y) = (dot(sub(p, a), u), dot(sub(p, a), v));
            if (0.16..0.84).contains(&(x / distance)) && y.abs() < 6.0 {
                n += 1.0;
                s += x;
                t += y;
                ss += x * x;
                st += x * y;
            }
        }
        if n < distance * 0.4 || n * ss - s * s < 1.0 {
            return None;
        }
        let k = (n * st - s * t) / (n * ss - s * s);
        Some((along(a, v, (t - k * s) / n), along(u, v, k)))
    }
    fn corners(ink: &[Pt], letters: [Pt; 3], small: bool) -> Option<[Pt; 3]> {
        let initial = letters.map(|p| {
            *ink.iter()
                .min_by(|&&a, &&b| len(sub(p, a)).total_cmp(&len(sub(p, b))))
                .unwrap()
        });
        let mut sides = Vec::new();
        for i in 0..3 {
            sides.push(fit(ink, initial[i], initial[(i + 1) % 3], small)?);
        }
        let mut nodes = [[0.0; 2]; 3];
        for i in 0..3 {
            let (p, u) = sides[i];
            let (q, v) = sides[(i + 2) % 3];
            let den = dot(u, normal(v));
            if den.abs() < if small { 0.24 } else { 0.3 } {
                return None;
            }
            nodes[i] = along(p, u, dot(sub(q, p), normal(v)) / den);
            if len(sub(nodes[i], initial[i])) > 9.0
                || !(5.0..=36.0).contains(&len(sub(nodes[i], letters[i])))
            {
                return None;
            }
        }
        Some(nodes)
    }

    // Cover all three segments, and account for every other connected
    // stroke. A tick, extension, missing side or stray altitude is unsafe.
    fn strokes(nodes: [Pt; 3], ink: &[Pt], right: Option<usize>, small: bool) -> Option<f64> {
        let mut unplaced = vec![true; ink.len()];
        let mut segment = |a: Pt, b: Pt| -> Option<()> {
            let d = len(sub(b, a));
            if d < 6.0 {
                return None;
            }
            let u = unit(sub(b, a));
            let mut bins = vec![false; (d / 3.0) as usize];
            for (j, &p) in ink.iter().enumerate() {
                let s = dot(sub(p, a), u);
                if s >= -5.0 && s <= d + 5.0 && dot(sub(p, a), normal(u)).abs() <= 2.4 {
                    unplaced[j] = false;
                    let index = ((s / d * bins.len() as f64) as usize).min(bins.len() - 1);
                    bins[index] = true;
                }
            }
            bins.iter().all(|v| *v).then_some(())
        };
        for i in 0..3 {
            segment(nodes[i], nodes[(i + 1) % 3])?;
        }
        let mut radius = 0.0;
        if let Some(i) = right {
            let v = nodes[i];
            let a = unit(sub(nodes[(i + 1) % 3], v));
            let b = unit(sub(nodes[(i + 2) % 3], v));
            if dot(a, b).abs() > 0.04 {
                return None;
            }
            // The visible elbow is the furthest ink on the internal
            // bisector near this vertex, well clear of the opposite side.
            let bisector = along(a, b, 1.0);
            let short = len(sub(nodes[(i + 1) % 3], v)).min(len(sub(nodes[(i + 2) % 3], v)));
            let limit = if small {
                (short * 0.46).min(22.0)
            } else {
                short * 0.22
            };
            radius = ink
                .iter()
                .map(|&p| sub(p, v))
                .filter(|&p| len(p) < limit * 1.5 && dot(p, normal(bisector)).abs() < 2.5)
                .map(|p| dot(p, bisector) / 2.0)
                .fold(0.0, f64::max);
            if !(7.0..=limit).contains(&radius) {
                return None;
            }
            let end = along(v, bisector, radius);
            segment(along(v, a, radius), end)?;
            segment(along(v, b, radius), end)?;
        }
        (!unplaced.iter().any(|v| *v)).then_some(radius)
    }

    fn nearest(nodes: [Pt; 3], point: Pt) -> usize {
        let mut best = 0;
        for i in 1..3 {
            if len(sub(point, nodes[i])) < len(sub(point, nodes[best])) {
                best = i;
            }
        }
        best
    }
    fn inside(nodes: [Pt; 3], point: Pt) -> bool {
        (0..3).all(|i| {
            let a = nodes[i];
            let n = normal(sub(nodes[(i + 1) % 3], a));
            dot(sub(point, a), n) * dot(sub(nodes[(i + 2) % 3], a), n) > 0.0
        })
    }
    type Word = (String, Pt);

    // A Type 3 font can lose a variable altogether and export a raised
    // circle as a zero. Check the ink as well as the PDF runs. Find the
    // tightest horizontal strip (some labels follow a tilted side), then
    // sample the middle of each character. Only use this path for evenly
    // spaced print with a visibly smaller, raised final glyph.
    fn printed_symbols(text: &str, ink: &[Pt]) -> bool {
        let extent = |axis| {
            let mut lo = f64::INFINITY;
            let mut hi = f64::NEG_INFINITY;
            for &p in ink {
                let t = dot(p, axis);
                lo = lo.min(t);
                hi = hi.max(t);
            }
            (lo, 1.0 + hi - lo)
        };
        let Some((height, top, u)) = (-70..=70)
            .step_by(2)
            .map(|degrees| {
                let (s, c) = (degrees as f64).to_radians().sin_cos();
                let (top, h) = extent([-s, c]);
                (h, top, [c, s])
            })
            .min_by(|a, b| a.0.total_cmp(&b.0))
        else {
            return false;
        };
        let (left, span) = extent(u);
        let step = span / (text.len() as f64 + 0.67);
        if !(7.5..=10.0).contains(&step) || !(1.2..=2.0).contains(&(height / step)) {
            return false;
        }
        for (i, c) in text.chars().chain(['°']).enumerate() {
            let mut lo = height;
            let mut hi = 0.0_f64;
            let mut count = 0;
            for &p in ink {
                let t = (dot(p, u) - left) / step - i as f64;
                if (0.12..0.77).contains(&t) {
                    let y = dot(p, normal(u)) - top;
                    lo = lo.min(y);
                    hi = hi.max(y);
                    count += 1;
                }
            }
            let h = (hi - lo) / step;
            let ok = match c {
                '-' => count >= 4 && h <= 0.35 && lo > height * 0.2,
                '+' => count >= 9 && (0.55..1.3).contains(&h),
                'a'..='z' => count >= 8 && (0.5..1.2).contains(&h),
                '0'..='9' => count >= 9 && (0.8..1.6).contains(&h),
                '°' => count >= 6 && (0.36..0.93).contains(&h) && hi < height * 0.65,
                _ => false,
            };
            if !ok {
                return false;
            }
        }
        true
    }

    // Map each numeric run to the nearest corner *before* comparing the
    // transcript. A superscript zero is often exported as a final digit,
    // and custom math fonts sometimes omit the variable from PDF text.
    fn lettering(
        nodes: [Pt; 3],
        letters: [Pt; 3],
        words: &[Word],
        labels: &[String; 3],
        x: char,
        ink: &[Pt],
    ) -> Option<()> {
        let mut groups = [vec![], vec![], vec![]];
        for word in words {
            if !inside(nodes, word.1) {
                return None;
            }
            groups[nearest(nodes, word.1)].push(word);
        }
        let mut counts = [0; 3];
        let mut symbols = [vec![], vec![], vec![]];
        for &p in ink {
            let i = nearest(letters, p);
            if len(sub(letters[i], p)) < 11.5 {
                counts[i] += 1;
            } else {
                if !inside(nodes, p) {
                    return None;
                }
                let k = nearest(nodes, p);
                if !groups[k]
                    .iter()
                    .any(|(s, c)| len(sub(p, *c)) < 13.0 + 4.0 * s.chars().count() as f64)
                {
                    return None;
                }
                symbols[k].push(p);
            }
        }
        for i in 0..3 {
            if inside(nodes, letters[i]) || !(10..=220).contains(&counts[i]) {
                return None;
            }
            let runs = &mut groups[i];
            let mark = &symbols[i];
            if labels[i] == "right" {
                if !runs.is_empty() || !mark.is_empty() {
                    return None;
                }
                continue;
            }
            if runs.is_empty() || mark.len() < 24 || mark.len() > 600 {
                return None;
            }
            runs.sort_by(|a, b| a.1[0].total_cmp(&b.1[0]));
            if runs
                .iter()
                .any(|(_, c)| !mark.iter().any(|p| len(sub(*c, *p)) < 8.0))
            {
                return None;
            }
            let text = runs
                .iter()
                .map(|w| w.0.as_str())
                .collect::<String>()
                .replace('?', &x.to_string());
            let printed = text.strip_suffix(['°', '0'])?;
            let expected = labels[i].strip_suffix('°')?.replace('−', "-");
            if (printed != expected
                && (!expected.contains(x) || printed != expected.replace(x, "")))
                || !printed_symbols(&expected, mark)
            {
                return None;
            }
        }
        Some(())
    }

    struct Printed {
        letters: [Pt; 3],
        nodes: [Pt; 3],
        words: Vec<Word>,
        ink: Vec<Pt>,
        other: Vec<Pt>,
    }
    fn printed(
        names: [char; 3],
        runs: &str,
        [pw, ph]: [u32; 2],
        [x0, y0, x1, y1]: [u32; 4],
        crop: &[u8],
        small: bool,
    ) -> Option<Printed> {
        if pw.max(ph) != 1800
            || x1 > pw
            || y1 > ph
            || x1 <= x0
            || y1 <= y0
            || !(100..=900).contains(&(x1 - x0))
            || !(100..=900).contains(&(y1 - y0))
            || runs.len() > 32768
        {
            return None;
        }
        let mut letters = [None; 3];
        let mut words = vec![];
        for (s, u, v) in serde_json::from_str::<Vec<(String, f64, f64)>>(runs).ok()? {
            if !(0.0..=1.0).contains(&u) || !(0.0..=1.0).contains(&v) {
                return None;
            }
            let p = [u * pw as f64 - x0 as f64, v * ph as f64 - y0 as f64];
            if p[0] < 0.0 || p[1] < 0.0 || p[0] >= (x1 - x0) as f64 || p[1] >= (y1 - y0) as f64 {
                continue;
            }
            if s.len() == 1 && s.as_bytes()[0].is_ascii_uppercase() {
                let i = names.iter().position(|&n| n == s.as_bytes()[0] as char)?;
                if letters[i].replace(p).is_some() {
                    return None;
                }
            } else {
                if s == "!" || s.is_empty() || words.len() >= 18 {
                    return None;
                }
                words.push((s, p));
            }
        }
        let letters = [letters[0]?, letters[1]?, letters[2]?];
        // The media store uses lossless WebP even when the page is a PNG.
        let format = image::guess_format(crop).ok()?;
        if !matches!(format, image::ImageFormat::Png | image::ImageFormat::WebP) {
            return None;
        }
        let img = image::load_from_memory_with_format(crop, format).ok()?;
        if img.width() != x1 - x0 || img.height() != y1 - y0 {
            return None;
        }
        let (ink, other) = split_ink(img.into_luma8(), small)?;
        let nodes = corners(&ink, letters, small)?;
        Some(Printed {
            letters,
            nodes,
            words,
            ink,
            other,
        })
    }

    pub(super) fn measure(
        alt: &str,
        parts: [&str; 2],
        runs: &str,
        page: [u32; 2],
        rect: [u32; 4],
        crop: &[u8],
    ) -> Option<Value> {
        let (names, choices, x) = angles(alt, parts)?;
        let Printed {
            letters,
            nodes,
            words,
            ink,
            other,
        } = printed(names, runs, page, rect, crop, false)?;
        let mut matches = choices.into_iter().filter_map(|labels| {
            let radius = strokes(nodes, &ink, labels.iter().position(|s| s == "right"), false)?;
            lettering(nodes, letters, &words, &labels, x, &other)?;
            Some((labels, radius))
        });
        let (labels, radius) = matches.next()?;
        if matches.next().is_some() {
            return None;
        }
        Some(drawing(names, nodes, &labels, radius, None))
    }

    // Side i goes from node i to node (i+1)%3. Check both orientations
    // of each named side. No missing length is inferred from the others.
    fn lengths(alt: &str) -> Option<([char; 3], usize, [u32; 3])> {
        let (title, measures) = alt.trim().trim_end_matches('.').split_once([';', ','])?;
        let (vertices, square) = title
            .strip_prefix("Right triangle ")
            .or_else(|| title.strip_prefix("Triangle "))?
            .split_once(" with ")?;
        let square = square
            .strip_prefix("right angle at ")
            .or_else(|| square.strip_prefix("a right angle at "))
            .or_else(|| square.strip_prefix("a right angle mark at "))?;
        let names: [char; 3] = vertices.chars().collect::<Vec<_>>().try_into().ok()?;
        if square.len() != 1
            || names.iter().any(|c| !c.is_ascii_uppercase())
            || (0..3).any(|i| names[i] == names[(i + 1) % 3])
        {
            return None;
        }
        let right = names
            .iter()
            .position(|&name| Some(name) == square.chars().next())?;
        let mut sides = [0; 3];
        for pair in measures.split(',') {
            let (edge, val) = pair.split_once('=')?;
            let edge = edge.trim();
            let value = val.trim().parse::<u32>().ok()?;
            let index = (0..3).find(|&i| {
                edge.len() == 2 && edge.contains(names[i]) && edge.contains(names[(i + 1) % 3])
            })?;
            if sides[index] != 0 || !(1..=999).contains(&value) || val.trim() != value.to_string() {
                return None;
            }
            sides[index] = value;
        }
        if sides.contains(&0)
            || sides[right].pow(2) + sides[(right + 2) % 3].pow(2) != sides[(right + 1) % 3].pow(2)
        {
            return None;
        }
        Some((names, right, sides))
    }

    pub(super) fn ratio(
        alt: &str,
        runs: &str,
        page: [u32; 2],
        rect: [u32; 4],
        crop: &[u8],
    ) -> Option<Value> {
        let (names, right, sides) = lengths(alt)?;
        let Printed {
            letters,
            nodes,
            words,
            ink,
            other,
        } = printed(names, runs, page, rect, crop, true)?;
        let radius = strokes(nodes, &ink, Some(right), true)?;
        if words.len() != 3 || letters.iter().any(|&p| inside(nodes, p)) {
            return None;
        }
        // Every digit must be visibly printed just outside its own side.
        // An extra mark or an unmapped glyph cannot be silently dropped.
        let mut labels = vec![];
        for p in letters {
            labels.push((p, 1));
        }
        let mut offsets = [0.0; 3];
        for (text, p) in words {
            let mut found = None;
            for i in 0..3 {
                let a = nodes[i];
                let edge = sub(nodes[(i + 1) % 3], a);
                let n = normal(unit(edge));
                let d = dot(sub(p, a), n);
                let t = dot(sub(p, a), unit(edge)) / len(edge);
                if (0.30..=0.70).contains(&t)
                    && (8.0..=28.0).contains(&d.abs())
                    && d * dot(sub(nodes[(i + 2) % 3], a), n) < 0.0
                {
                    if found.is_some() {
                        return None;
                    }
                    found = Some((i, d.signum()));
                }
            }
            let (i, sign) = found?;
            if offsets[i] != 0.0 || text != sides[i].to_string() {
                return None;
            }
            offsets[i] = sign * 22.0;
            labels.push((p, text.len()));
        }
        let mut seen = [0; 6];
        for p in other {
            let i = labels.iter().position(|&(center, count)| {
                (p[0] - center[0]).abs() <= (count * 5 + 4) as f64
                    && (p[1] - center[1]).abs() <= 10.0
            })?;
            seen[i] += 1;
        }
        if labels
            .iter()
            .enumerate()
            .any(|(i, (_, n))| seen[i] < 12 * n)
        {
            return None;
        }
        let mut marks = [String::new(), String::new(), String::new()];
        marks[right] = "right".into();
        Some(drawing(
            names,
            nodes,
            &marks,
            radius,
            Some((sides, offsets)),
        ))
    }

    // Bound angle labels and right-square markers move with the vertices.
    // Use one uniform scale and fixed padding independent of crop margins.
    fn drawing(
        names: [char; 3],
        nodes: [Pt; 3],
        labels: &[String; 3],
        radius: f64,
        lengths: Option<([u32; 3], [f64; 3])>,
    ) -> Value {
        let bounds = |axis: usize| {
            let min = nodes.iter().map(|p| p[axis]).fold(f64::INFINITY, f64::min);
            (
                min,
                nodes
                    .iter()
                    .map(|p| p[axis])
                    .fold(f64::NEG_INFINITY, f64::max)
                    - min,
            )
        };
        let (left, w) = bounds(0);
        let (top, h) = bounds(1);
        let scale = (if lengths.is_some() { 320.0 } else { 620.0 }) / w.max(h);
        let mut g = json!({"nodes":{},"segments":[],"angles":[],"labels":[]});
        for (i, &name) in names.iter().enumerate() {
            let [a, b] = nodes[i];
            let coord = |x: f64| (x * scale + 56.0).round();
            g["nodes"][name.to_string()] = json!([coord(a - left), coord(b - top)]);
            let next = names[(i + 1) % 3];
            let prev = names[(i + 2) % 3];
            let mut segment = json!({"from":name,"to":next,"width":3});
            if let Some((values, offsets)) = lengths {
                segment["label"] = json!(values[i].to_string());
                segment["label_offset"] = json!(offsets[i]);
                segment["width"] = json!(2);
            }
            g["segments"].as_array_mut().unwrap().push(segment);
            let mut label = json!({"vertex":name,"from":next,"to":prev});
            if labels[i] == "right" {
                label["right"] = json!(true);
                label["radius"] = json!((radius * scale).round().clamp(14.0, 48.0));
            } else {
                label["label"] = json!(labels[i]);
                label["label_size"] = json!(26);
            }
            if !labels[i].is_empty() {
                g["angles"].as_array_mut().unwrap().push(label);
            }
            let a = unit(sub(nodes[i], nodes[(i + 1) % 3]));
            let b = unit(sub(nodes[i], nodes[(i + 2) % 3]));
            let [dx, dy] = unit(along(a, b, 1.0));
            g["labels"]
                .as_array_mut()
                .unwrap()
                .push(json!({"node":name,"text":name,
                "size":if lengths.is_some() {20} else {28},"offset":[(dx*28.0).round(),(dy*28.0+9.0).round()]}));
        }
        json!({"diagram":g.to_string(),"width":(scale*w+112.0).round(),
            "height":(scale*h+112.0).round(),"font":"Sans"})
    }
}
