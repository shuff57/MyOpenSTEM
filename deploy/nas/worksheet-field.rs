// Included in printed_angles to share the PDF/crop alignment, visible
// label and arrow checks. The derivative and initial condition are never
// inputs. Only a complete rectangular lattice with one direction per
// column can use the compact, editable column representation.
pub(super) fn field(data: &str, size: [u32; 2], rect: [u32; 4], crop: &[u8]) -> Option<Value> {
    let (mut ink, words, paths) = crop_paths(true, data, size, rect, crop)?;
    let (mut axes, mut arrows, mut bars, mut strokes) = (vec![], vec![], vec![], vec![]);
    let mut color = String::new();
    for (kind, p) in paths {
        match (kind.as_str(), p.as_slice()) {
            ("line", [a, b]) if dist(*a, *b) > 140. && axes.len() < 2 => {
                axes.push(Line {
                    ends: [*a, *b],
                    arrows: [false; 2],
                });
            }
            ("arrow", _) if p.len() == 6 && arrows.len() < 4 => arrows.push(p),
            ("bar", [a, b])
                if bars.len() < 2 && a[1] == b[1] && (8.0..=23.0).contains(&(b[0] - a[0])) =>
            {
                bars.push([*a, *b]);
            }
            ("#0000aa" | "#0000ff", [a, b])
                if strokes.len() < 625 && (5.0..=32.0).contains(&dist(*a, *b)) =>
            {
                if a[0] >= b[0] || (!color.is_empty() && color != kind) {
                    return None;
                }
                color = kind;
                ink.stroke(*a, *b, 2)?;
                strokes.push((step(*a, diff(*b, *a), 0.5), [b[0] - a[0], a[1] - b[1]]));
            }
            _ => return None,
        }
    }
    if axes.len() != 2 || arrows.len() != 4 {
        return None;
    }
    for p in arrows {
        arrow(&mut axes, &p, &mut ink)?;
    }
    if axes.iter().any(|line| line.arrows != [true, true]) {
        return None;
    }
    for [a, b] in axes
        .iter()
        .map(|line| line.ends)
        .chain(bars.iter().copied())
    {
        // Direction strokes can obscure a short section of either axis.
        // Only pixels already covered by real blue strokes can substitute.
        let n = dist(a, b).ceil() as usize;
        let mut black = 0;
        for i in 0..=n {
            let p = step(a, diff(b, a), i as f64 / n as f64);
            let (lo, hi) = (diff(p, [1.65; 2]), step(p, [1.; 2], 1.65));
            if ink.cover(lo, hi, 1) > 0 {
                black += 1;
            } else if !(lo[1].ceil() as usize..=hi[1] as usize).any(|j| {
                (lo[0].ceil() as usize..=hi[0] as usize).any(|k| {
                    j < ink.h
                        && k < ink.w
                        && ink.pixels[j * ink.w + k] == 2
                        && ink.seen[j * ink.w + k]
                })
            }) {
                return None;
            }
        }
        if black * 2 < n {
            return None;
        }
    }
    if ink.pixels.iter().zip(ink.seen).any(|(p, s)| *p != 0 && !s) {
        return None;
    }
    if axes[0].ends[0][0] == axes[0].ends[1][0] {
        axes.swap(0, 1);
    }
    let [[x0, y], [x1, y2]] = axes[0].ends;
    let [[x, y1], [x2, y0]] = axes[1].ends;
    let mid = [x, y];
    let span = x1 - x0;
    if x != x2
        || y != y2
        || span < 140.
        || (y1 - y0 - span).abs() > 1.5
        || (x0 + x1 - 2. * x).abs() > 1.5
        || (y0 + y1 - 2. * y).abs() > 1.5
    {
        return None;
    }
    let bars = bars
        .into_iter()
        .map(|[a, b]| step(a, diff(b, a), 0.5))
        .collect();
    field_params(mid, span, words, bars, strokes, &color)
}

fn field_params(
    origin: Pt,
    span: f64,
    words: Vec<Word>,
    bars: Vec<Pt>,
    mut strokes: Vec<(Pt, Pt)>,
    color: &str,
) -> Option<Value> {
    if !(25..=625).contains(&strokes.len()) {
        return None;
    }
    let mut labels: Vec<(String, Pt)> = words
        .into_iter()
        .map(|(s, a, b)| (s.replace('−', "-"), diff(step(a, diff(b, a), 0.5), origin)))
        .collect();
    let take = |labels: &mut Vec<(String, Pt)>, s: &str, p: Pt, tol: Pt| -> Option<Pt> {
        let mut hits = labels.iter().enumerate().filter(|(_, (t, a))| {
            s == t && (a[0] - p[0]).abs() < tol[0] && (a[1] - p[1]).abs() < tol[1]
        });
        let (i, _) = hits.next()?;
        if hits.next().is_some() {
            return None;
        }
        Some(labels.swap_remove(i).1)
    };
    take(&mut labels, "x", [span / 2., 17.], [13., 11.])?;
    take(&mut labels, "y", [15., -span / 2.], [11., 14.])?;
    // Read symmetric integer ticks on the vertical axis and fit the
    // height of one unit. Never derive it from the problem's equation.
    let extreme = labels
        .iter()
        .filter(|(_, p)| p[0] < 0. && p[0] > -28. && p[1] < -20.)
        .min_by(|a, b| a.1[1].total_cmp(&b.1[1]))?;
    let max = extreme.0.parse::<i32>().ok()?;
    if !(2..=6).contains(&max) {
        return None;
    }
    let mut unit_px = 0.;
    for i in 1..=max {
        let d = span / (2. * max as f64 + 1.) * i as f64;
        let hi = take(&mut labels, &i.to_string(), [-9., -d], [10., 5.])?;
        let lo = take(&mut labels, &(-i).to_string(), [-13., d], [12., 5.])?;
        unit_px += (lo[1] - hi[1]) / (2. * i as f64);
    }
    unit_px /= max as f64;
    if !(25.0..=80.0).contains(&unit_px) || (span / unit_px - 2. * max as f64 - 1.).abs() > 0.15 {
        return None;
    }
    let pi = !bars.is_empty();
    if pi {
        if bars.len() != 2 || !(3.25..4.70).contains(&(span / (2. * unit_px))) {
            return None;
        }
        for k in [-1., 1.] {
            let x = k * PI * unit_px;
            // The minus is beside the fraction. Center the whole label.
            let fraction = x / 2. + if k < 0. { 6. } else { 0. };
            take(&mut labels, "π", [x, 12.], [6., 5.])?;
            take(&mut labels, "π", [fraction, 12.], [4., 5.])?;
            take(&mut labels, "2", [fraction, 34.], [4., 6.])?;
            if k < 0. {
                take(&mut labels, "-", [x - 6., 12.], [6., 5.])?;
                take(&mut labels, "-", [fraction - 14., 22.], [7., 6.])?;
            }
            if !bars
                .iter()
                .any(|&p| dist(diff(p, origin), [fraction, 23.]) < 4.)
            {
                return None;
            }
        }
    } else {
        for i in -max..=max {
            if i != 0 {
                take(
                    &mut labels,
                    &i.to_string(),
                    [unit_px * i as f64, 11.],
                    [4., 7.],
                )?;
            }
        }
    }
    if !labels.is_empty() {
        return None;
    }
    let pitch = unit_px / 2.;
    let rows = 4 * max as usize + 1;
    let columns = strokes.len() / rows;
    if !(5..=25).contains(&columns) || columns % 2 == 0 || columns * rows != strokes.len() {
        return None;
    }
    // Avoid magnifying the small quantization errors in short, nearly
    // vertical strokes. Retain dx,dy rather than fitting a slope.
    strokes.sort_by(|a, b| a.0[0].total_cmp(&b.0[0]));
    let length = strokes.iter().map(|(_, v)| len(*v)).sum::<f64>() / strokes.len() as f64;
    if !(0.25..0.85).contains(&(length / pitch)) {
        return None;
    }
    let half = (columns / 2) as i32;
    let mut values = vec![];
    for (i, column) in strokes.chunks_mut(rows).enumerate() {
        column.sort_by(|a, b| a.0[1].total_cmp(&b.0[1]));
        let expected = (i as i32 - half) as f64 * if pi { PI / 6. } else { 0.5 };
        let mut avg = [0., 0.];
        for (j, (p, d)) in column.iter().enumerate() {
            let at = [expected * unit_px, (j as f64 - 2. * max as f64) * pitch];
            if dist(diff(*p, origin), at) > 0.95 || (len(*d) - length).abs() > 0.75 {
                return None;
            }
            avg = step(avg, *d, 1. / rows as f64);
        }
        if column.iter().any(|(_, d)| dist(*d, avg) > 0.68) {
            return None;
        }
        values.push(format!(
            "{expected:.6}, {:.5}, {:.5}",
            avg[0] / unit_px,
            avg[1] / unit_px
        ));
    }
    let range = span / (2. * unit_px);
    let label = if pi {
        "-pi = −π; -pi/2 = −π/2; pi/2 = π/2; pi = π"
    } else {
        ""
    };
    Some(
        json!({"mode":"Column directions","columns":values.join("\n"),"slope":"","segments":"",
        "xmin":-range,"xmax":range,"ymin":-range,"ymax":range,"xstep":1,"ystep":1,"sample_ystep":0.5,
        "segment_length":length/unit_px,"color":color,"line_width":2.4,"grid":false,"arrows":true,
        "numbers":true,"origin_zero":false,"tick_marks":false,"x_tick_labels":label,"number_font":"Serif",
        "number_size":12,"stacked_fractions":false,"xlabel":"𝑥","ylabel":"𝑦"}),
    )
}
