// Added to the measured drawing module in the offline runtime suite.
#[cfg(test)]
mod studio_direction_fields {
    use super::*;

    const ORIGIN: Pt = [180., 180.];
    const WIDTH: f64 = 280.;
    type Sample = (Vec<Word>, Vec<Pt>, Vec<(Pt, Pt)>);

    // Generate a symmetric field independently of the PDF extractor.
    // Different rows have identical vectors only within a given column.
    fn sample(fractions: bool) -> Sample {
        let mut words = Vec::new();
        let mut bars = Vec::new();
        let mut strokes = Vec::new();
        let mut label = |s: &str, x: f64, y: f64| {
            let p = step(ORIGIN, [x, y], 1.);
            words.push((s.to_owned(), diff(p, [4., 6.]), step(p, [4., 6.], 1.)));
        };
        label("x", 140., 17.);
        label("y", 15., -140.);
        for i in [-3, -2, -1, 1, 2, 3] {
            let pos = i as f64 * 40.;
            label(&i.to_string(), -10., -pos);
            if !fractions {
                label(&i.to_string(), pos, 11.);
            }
        }
        if fractions {
            for dir in [-1., 1.] {
                let x = dir * 40. * PI;
                let f = x / 2. + if dir < 0. { 6. } else { 0. };
                label("π", x, 12.);
                label("π", f, 12.);
                label("2", f, 34.);
                if dir < 0. {
                    label("−", x - 6., 12.);
                    label("−", f - 14., 22.);
                }
                bars.push(step(ORIGIN, [f, 23.], 1.));
            }
        }
        for x in -6..=6 {
            let u = x as f64 * if fractions { PI / 6. } else { 0.5 };
            for y in -6..=6 {
                let center = step(ORIGIN, [40. * u, y as f64 * 20.], 1.);
                let v = match x {
                    -6..=-1 => [6., -8.],
                    0 => [10., 0.],
                    _ => [6., 8.],
                };
                strokes.push((center, v));
            }
        }
        (words, bars, strokes)
    }

    fn read((words, bars, strokes): Sample) -> Option<Value> {
        field_params(ORIGIN, WIDTH, words, bars, strokes, "#0000aa")
    }

    #[test]
    fn preserves_signed_directions_and_scale() {
        for pi in [false, true] {
            let mut parts = sample(pi);
            parts.0.reverse();
            parts.2.reverse();
            let result = read(parts).unwrap();
            let lines: Vec<_> = result["columns"].as_str().unwrap().lines().collect();
            assert_eq!(result["slope"], "");
            assert_eq!(result["color"], "#0000aa");
            assert_eq!(result["xmax"], 3.5);
            assert_eq!(result["segment_length"], 0.25);
            assert_eq!(lines.len(), 13);
            assert_eq!(lines[6], "0.000000, 0.25000, 0.00000");
            assert!(lines[0].ends_with(", 0.15000, -0.20000"));
            assert!(lines[12].ends_with(", 0.15000, 0.20000"));
            assert!(lines[12].starts_with(if pi { "3.141593," } else { "3.000000," }));
            assert_eq!(
                result["x_tick_labels"].as_str().unwrap().contains("−π/2"),
                pi
            );
        }
    }

    #[test]
    fn ambiguous_or_incomplete_vector_fields_need_a_redraw() {
        for pi in [false, true] {
            for damage in 0..9 {
                let mut s = sample(pi);
                match damage {
                    0 => s.0[0].0 = "y".to_string(),
                    1 => s.0.push(s.0[3].clone()),
                    2 => {
                        s.0.pop();
                    }
                    3 => {
                        s.2.pop();
                    }
                    4 => s.2[6].1 = [8., 6.],
                    5 => s.2[2].0[0] += 1.5,
                    6 => s.2[2] = s.2[3],
                    7 => s.2[1].1 = [3., -4.],
                    _ => s.1.push(ORIGIN),
                }
                assert!(
                    read(s).is_none(),
                    "damage {damage} in field with fractions={pi}"
                );
            }
        }
    }
}
