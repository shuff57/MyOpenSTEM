// Included next to the measured redrawer in the offline runtime tests.
#[cfg(test)]
mod studio_triangles {
    use super::triangles::measure;
    use image::{GrayImage, ImageFormat, Luma};
    use serde_json::{Value, json};

    const ALT: &str =
        "Triangle ABC with angle C labeled 35°, a right-angle mark at A and angle B labeled x+15°";
    const PARTS: [&str; 2] = ["4) x = ___", "4) ∠B = ___"];
    const BLACK: Luma<u8> = Luma([0]);
    const WHITE: Luma<u8> = Luma([255]);
    fn print(img: &mut GrayImage, x: u32, y: u32, text: &str) {
        // Three small raster digits, arithmetic signs and a raised circle.
        for (i, c) in text.chars().enumerate() {
            let x = x + i as u32 * 9;
            for v in 0..14 {
                for u in 0..7 {
                    if match c {
                        '1' => v >= 3 && (u == 3 || v == 13 || (v < 6 && v + u == 6)),
                        '3' => v >= 3 && (u == 6 || matches!(v, 3 | 8 | 13)),
                        '5' => {
                            v >= 3
                                && (matches!(v, 3 | 8 | 13) || if v < 8 { u == 0 } else { u == 6 })
                        }
                        'x' => v >= 6 && (u == v - 6 || u + v == 12),
                        '+' => v == 8 || (u == 3 && (4..=12).contains(&v)),
                        '°' => v <= 5 && u <= 4 && (v == 0 || v == 5 || u == 0 || u == 4),
                        'A' => u == 0 || u == 6 || v == 0 || v == 6,
                        'B' => u == 0 || u == 6 || matches!(v, 0 | 6 | 13),
                        'C' => u == 0 || v == 0 || v == 13,
                        _ => panic!("Unsupported test glyph {c}"),
                    } {
                        img.put_pixel(x + u, y + v, BLACK);
                    }
                }
            }
        }
    }
    fn sample() -> (GrayImage, Value) {
        let mut img = GrayImage::from_pixel(350, 340, WHITE);
        for i in 40..=300 {
            for (a, b) in [(40, i), (i, 300), (i, i)] {
                img.put_pixel(a, b, BLACK);
            }
        }
        for i in 0..=16 {
            img.put_pixel(40 + i, 284, BLACK);
            img.put_pixel(56, 284 + i, BLACK);
        }
        let mut words = vec![];
        for (x, y, text, token, offset) in [
            (16, 307, "A", "A", 3),
            (20, 16, "B", "B", 3),
            (315, 307, "C", "C", 3),
            (52, 110, "x+15°", "+150", 24),
            (213, 272, "35°", "350", 11),
        ] {
            print(&mut img, x, y, text);
            words.push(json!([
                token,
                (x + offset) as f64 / 1200.,
                (y + 7) as f64 / 1800.
            ]));
        }
        (img, json!(words))
    }
    fn read(
        img: &GrayImage,
        runs: &Value,
        alt: &str,
        parts: [&str; 2],
        format: ImageFormat,
    ) -> Option<Value> {
        let mut data = std::io::Cursor::new(Vec::new());
        img.write_to(&mut data, format).unwrap();
        measure(
            alt,
            parts,
            &runs.to_string(),
            [1200, 1800],
            [0, 0, 350, 340],
            data.get_ref(),
        )
    }
    #[test]
    fn editable_angles_and_original_orientation_in_both_media_formats() {
        let (img, mut runs) = sample();
        let png = read(&img, &runs, ALT, PARTS, ImageFormat::Png).unwrap();
        for part in ["4) $x$ = ___", r"4) \(x\) = ___"] {
            assert_eq!(
                read(&img, &runs, ALT, [part, PARTS[1]], ImageFormat::Png).unwrap(),
                png
            );
        }
        runs[3][0] = json!("?+150");
        let webp = read(
            &img,
            &runs,
            &ALT.replace('°', "⁰"),
            [PARTS[1], PARTS[0]],
            ImageFormat::WebP,
        )
        .unwrap();
        assert_eq!(png, webp);
        let graph: Value = serde_json::from_str(png["diagram"].as_str().unwrap()).unwrap();
        assert_eq!(graph["nodes"]["A"], json!([56.0, 676.0]));
        assert_eq!(graph["angles"][0]["right"], true);
        assert_eq!(graph["angles"][1]["label"], "x+15°");
        assert_eq!(graph["angles"][1]["vertex"], "B");
        assert_eq!(graph["angles"][2]["label"], "35°");
        assert_eq!(graph["segments"].as_array().unwrap().len(), 3);
    }
    #[test]
    fn right_triangle_requires_the_actual_square_at_the_named_corner() {
        let (mut img, runs) = sample();
        let described = "Right triangle ABC with a right angle at A, angle B labeled x+15° and angle C labeled 35°";
        let expected = read(&img, &runs, ALT, PARTS, ImageFormat::Png).unwrap();
        assert_eq!(
            read(&img, &runs, described, PARTS, ImageFormat::Png).unwrap(),
            expected
        );
        for wrong in [
            described.replace("at A", "at C"),
            described.replace("angle at A", "angle marked at B"),
            described.replace("angle at A", "angle possibly marked at A"),
            described.replace("a right angle at A", "angle A labeled 90°"),
            described.replace("right angle", "possible right angle"),
            described.replace("angle C labeled 35°", "a right angle at C"),
        ] {
            assert!(read(&img, &runs, &wrong, PARTS, ImageFormat::Png).is_none());
        }
        // The two perpendicular sides are still there, but the square isn't.
        for i in 1..=16 {
            img.put_pixel(40 + i, 284, WHITE);
            img.put_pixel(56, 300 - i, WHITE);
        }
        assert!(read(&img, &runs, described, PARTS, ImageFormat::Png).is_none());
        let marked = described.replace("angle at A", "angle marked at A");
        assert!(read(&img, &runs, &marked, PARTS, ImageFormat::Png).is_none());
    }
    #[test]
    fn require_one_visible_assignment_of_unordered_marks() {
        let (img, runs) = sample();
        let expected = read(&img, &runs, ALT, PARTS, ImageFormat::Png).unwrap();
        let caption = "Right triangle ABC with angles labelled 35° and x+15°.";
        let fields = ["$x = $ ___", r"$\angle B = $ ___"];
        for alt in [
            caption,
            "Right triangle ABC with angles labeled x+15° and 35°",
            "Triangle ABC with angle C = 35⁰, a right angle mark at A and angle B = x+15⁰",
            "Triangle ABC with angle C labelled 35°, a right angle at A and angle B labelled x+15°",
            "Triangle ABC with a right angle marked at A, angle B labeled x+15⁰ and angle C labeled 35⁰",
            "Triangle ABC with a right-angle marked at A, angle B labeled x+15° and angle C labeled 35°",
        ] {
            for parts in [fields, [r"\(\angle B\) = ___", r"\(x = \) ___"], PARTS] {
                assert_eq!(
                    read(&img, &runs, alt, parts, ImageFormat::Png).unwrap(),
                    expected
                );
            }
        }
        for alt in [
            "Triangle ABC with angles labelled 35° and x+15°",
            "Triangle ABC with angles labelled 35°, 90°, and x+15°",
            "Right triangle ABC with angles labelled x+15° and x+15°",
            "Right triangle ABC with angles labelled 36° and x+15°",
            "Right triangle ABC with angles labelled 35° and x−15°",
            "Right triangle ABC with angles labelled 35° and y+15°",
            "Right triangle ABC with angles labelled 35° and x+15°; find a side",
            "Right triangle ABA with angles labelled 35° and x+15°",
        ] {
            assert!(
                read(&img, &runs, alt, fields, ImageFormat::Png).is_none(),
                "{alt}"
            );
        }
        for bad in [
            r"$\angle C = $ ___",
            r"$\angleB = $ ___",
            r"$\angle B = 10$ ___",
            r"$\angle B = \) ___",
            r"\angle B = ___",
            r"$$\angle B =$$ ___",
        ] {
            assert!(read(&img, &runs, caption, [fields[0], bad], ImageFormat::Png).is_none());
        }
    }
    #[test]
    fn match_each_given_by_position_with_or_without_equal_measures() {
        for given in ["55", "35"] {
            let (mut img, mut words) = sample();
            // Remove the right-angle square and print a third expression.
            for i in 1..=16 {
                img.put_pixel(40 + i, 284, WHITE);
                img.put_pixel(56, 300 - i, WHITE);
            }
            print(&mut img, 57, 257, &format!("{given}°"));
            words.as_array_mut().unwrap().push(json!([
                format!("{given}0"),
                68.0 / 1200.,
                264.0 / 1800.
            ]));
            let named =
                format!("Triangle ABC with angle A = {given}°, angle B = x+15° and angle C = 35°");
            let expected = read(&img, &words, &named, PARTS, ImageFormat::Png).unwrap();
            for labels in [
                format!("35°, {given}°, and x+15°"),
                format!("x+15°, {given}° and 35°"),
            ] {
                let alt = format!("Triangle ABC with angles labelled {labels}.");
                assert_eq!(
                    read(&img, &words, &alt, PARTS, ImageFormat::Png).unwrap(),
                    expected
                );
            }
            let wrong = "Triangle ABC with angles labelled 35°, 15°, and x+15°.";
            assert!(read(&img, &words, wrong, PARTS, ImageFormat::Png).is_none());
        }
    }
    #[test]
    fn never_silently_drop_or_swap_content() {
        let (img, words) = sample();
        for bad in [
            ALT.replace("35°", "36°"),
            ALT.replace("x+", "x-"),
            ALT.replace("x+", "y+"),
            ALT.replace("B labeled", "C labeled"),
            ALT.replace("ABC", "ABD"),
            ALT.replace("35°", "x+5°"),
            ALT.replace("35°", "180°"),
            ALT.replace("35°", "35"),
            ALT.replace("a right-angle mark at A", "angle A labeled 90°"),
            ALT.replace("C labeled 35°", "B labeled 35°")
                .replace("B labeled x", "C labeled x"),
            format!("{ALT} with a midpoint"),
        ] {
            assert!(
                read(&img, &words, &bad, PARTS, ImageFormat::Png).is_none(),
                "{bad}"
            );
        }
        for field in ["$x", "x$", "$$x$$", "$y$", "$x+1$", r"\(x$", r"\(XY\)"] {
            let part = format!("4) {field} = ___");
            assert!(read(&img, &words, ALT, [&part, PARTS[1]], ImageFormat::Png).is_none());
        }
        for other in [
            "5) ∠B = ___",
            "∠B = ___",
            "4) ∠A = ___",
            "4) $∠B$ = ___",
            "4) B = ___",
            "4) ∠B = 33°",
            "4) why ∠B = ___",
            "4) ∠B = ___ and ___",
        ] {
            assert!(read(&img, &words, ALT, [PARTS[0], other], ImageFormat::Png).is_none());
        }
        for (i, word) in [(0, "B"), (1, "D"), (2, "!"), (3, "x+140"), (4, "3500")] {
            let mut bad = words.clone();
            bad[i][0] = json!(word);
            assert!(read(&img, &bad, ALT, PARTS, ImageFormat::Png).is_none());
        }
        for (a, b, w, h) in [
            (52, 110, 7, 14),
            (56, 285, 1, 15),
            (40, 154, 1, 15),
            (213, 272, 7, 14),
            (231, 272, 6, 7),
            (20, 16, 8, 15),
            (64, 114, 1, 4),
        ] {
            let mut bad = img.clone();
            for i in a..a + w {
                for j in b..b + h {
                    bad.put_pixel(i, j, WHITE);
                }
            }
            assert!(
                read(&bad, &words, ALT, PARTS, ImageFormat::Png).is_none(),
                "missing at {a},{b}"
            );
        }
        for (a, b) in [(40, 170), (80, 182), (0, 30)] {
            let mut bad = img.clone();
            for i in a..a + 35 {
                bad.put_pixel(i, b, BLACK);
            }
            assert!(read(&bad, &words, ALT, PARTS, ImageFormat::Png).is_none());
        }
    }
}
