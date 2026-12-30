// Construct our own source pages. A missing stroke, a changed label,
// or an unrelated mark must return control to the regular importer.
#[cfg(test)]
mod studio_measured_figures {
    use super::{printed_angles, triangles, worksheet_box, worksheet_trajectory, worksheet_venn};
    use image::{GrayImage, ImageFormat, Luma};
    use serde_json::{Value, json};
    fn bytes(img: &GrayImage) -> Vec<u8> {
        let mut out = std::io::Cursor::new(Vec::new());
        img.write_to(&mut out, ImageFormat::Png).unwrap();
        out.into_inner()
    }
    fn page(body: &str, w: u32, h: u32) -> GrayImage {
        let svg = format!(
            r##"<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}"><rect width="{w}" height="{h}" fill="white"/><g font-family="Liberation Sans" font-size="22">{body}</g></svg>"##
        );
        image::load_from_memory(&crate::figures::to_png(&svg, 1.).unwrap())
            .unwrap()
            .to_luma8()
    }

    fn club_page() -> GrayImage {
        page(
            r#"
        <text x="220" y="31" font-weight="bold" text-anchor="middle">Clubs at School</text>
        <g fill="none" stroke="black" stroke-width="2">
          <circle cx="138" cy="184" r="96"/><circle cx="266" cy="153" r="96"/>
          <circle cx="227" cy="279" r="96"/>
        </g><g text-anchor="middle">
        <text x="36" y="96">Art</text><text x="363" y="81">Chess</text>
        <text x="369" y="354">Dance</text>
        <text x="103" y="191">24</text><text x="275" y="134">7</text>
        <text x="220" y="318">6</text><text x="192" y="155">5</text>
        <text x="173" y="254">8</text><text x="258" y="221">9</text>
        <text x="210" y="213">3</text></g>"#,
            423,
            396,
        )
    }

    #[test]
    fn all_seven_regions_need_independent_counts_and_closed_rings() {
        let alt = "Venn diagram titled Clubs at School with three overlapping circles labelled Chess, Dance and Art, with a number in each region";
        let review = |ink: &str| {
            json!([{"replies":[{"result":{"figures":[{
                "complete":true,"problems":[],"boundary_evidence":{"outer_ink":{"status":"included","evidence":ink}}
            }]}}]}])
        };
        let proof = review("Art, Chess and Dance. Counts 5, 8, 3, 24, 7, 9 and 6.");
        let im = club_page();
        let read =
            |src: &GrayImage, report: &Value| worksheet_venn::measure(alt, &bytes(src), report);
        let params = read(&im, &proof).expect("clear set diagram");
        let d: Value = serde_json::from_str(params["diagram"].as_str().unwrap()).unwrap();
        assert_eq!(d["ellipses"].as_array().unwrap().len(), 3);
        let labels = d["labels"].as_array().unwrap();
        assert_eq!(labels.len(), 11);
        for (text, x, y) in [
            ("24", 103., 191.),
            ("7", 275., 134.),
            ("6", 220., 318.),
            ("5", 192., 155.),
            ("8", 173., 254.),
            ("9", 258., 221.),
            ("3", 210., 213.),
            ("Art", 36., 96.),
            ("Chess", 363., 81.),
            ("Dance", 369., 354.),
        ] {
            let label = labels.iter().find(|l| l["text"] == text).unwrap();
            assert!((label["at"][0].as_f64().unwrap() - x).abs() < 3.);
            assert!((label["at"][1].as_f64().unwrap() - y).abs() < 4.);
        }
        crate::figure_agent::render_png("geometry-diagram", &params).unwrap();
        assert!(
            read(
                &im,
                &review("Art, Chess and Dance. Counts 5, 8, 3, 29, 7, 9 and 6.")
            )
            .is_none()
        );
        assert!(
            read(
                &im,
                &review("Art, Chess and Music. Counts 5, 8, 3, 24, 7, 9 and 6.")
            )
            .is_none()
        );
        assert!(read(&im, &Value::Null).is_none());
        for (x, y, w, h, v) in [
            (35, 170, 18, 33, 255),
            (60, 153, 80, 63, 197),
            (83, 138, 22, 18, 240),
            (255, 111, 32, 30, 255),
            (314, 149, 15, 12, 0),
            (352, 203, 24, 19, 0),
        ] {
            let mut bad = im.clone();
            for i in x..x + w {
                for j in y..y + h {
                    bad.put_pixel(i, j, Luma([v]));
                }
            }
            assert!(read(&bad, &proof).is_none(), "{x}, {y}");
        }
    }

    #[test]
    fn separate_ratio_sides_from_angles_and_do_not_guess_a_right_angle() {
        let mut im = GrayImage::from_pixel(330, 330, Luma([255]));
        for i in 40..=280 {
            for (x, y) in [(40, i), (i, 280), (i, i)] {
                im.put_pixel(x, y, Luma([0]));
            }
        }
        for i in 0..=15 {
            im.put_pixel(40 + i, 265, Luma([0]));
            im.put_pixel(55, 265 + i, Luma([0]));
        }
        let mut words = vec![];
        for (x, y, token) in [
            (19, 295, "A"),
            (26, 21, "B"),
            (300, 292, "C"),
            (22, 152, "3"),
            (175, 149, "5"),
            (158, 298, "4"),
        ] {
            // The PDF glyph and the caption supply the text. Detached
            // marks at all six corresponding centres must be visible.
            for a in x - 2..=x + 2 {
                for b in y - 4..=y + 4 {
                    im.put_pixel(a, b, Luma([0]));
                }
            }
            words.push(json!([token, x as f64 / 1200., y as f64 / 1800.]));
        }
        let read = |img: &GrayImage, caption: &str, words: &Vec<Value>| {
            triangles::ratio(
                caption,
                &json!(words).to_string(),
                [1200, 1800],
                [0, 0, 330, 330],
                &bytes(img),
            )
        };
        let alt = "Right triangle ABC with right angle at A, AB = 3, BC = 5, AC = 4";
        let p = read(&im, alt, &words).expect("all lengths on the correct sides");
        let d: Value = serde_json::from_str(p["diagram"].as_str().unwrap()).unwrap();
        assert_eq!(d["segments"].as_array().unwrap().len(), 3);
        assert_eq!(read(&im, &alt.replace("A,", "A;"), &words), Some(p.clone()));
        for other in [
            alt.replace("AB = 3", "AB = 4"),
            alt.replace("AB = 3", "AC = 3"),
            alt.replace("A,", "B,"),
            alt.replace("BC = 5", "BC = 05"),
            alt.replace("AC = 4", "AC = 4, AC = 4"),
        ] {
            assert!(read(&im, &other, &words).is_none());
        }
        words.swap(3, 5);
        words[3][0] = json!("3");
        words[5][0] = json!("4");
        assert!(read(&im, alt, &words).is_none());
        words[3][0] = json!("4");
        words[5][0] = json!("3");
        for y in 250..=279 {
            for x in 41..=58 {
                im.put_pixel(x, y, Luma([255]));
            }
        }
        assert!(read(&im, alt, &words).is_none());
    }

    #[test]
    fn intersecting_lines_are_not_two_disconnected_rays() {
        use printed_angles::{Task, measure, task};
        let mut im = GrayImage::from_pixel(180, 180, Luma([255]));
        for i in 18..=162 {
            im.put_pixel(90, i, Luma([0]));
            im.put_pixel(i, 90, Luma([0]));
        }
        for i in 54..=62 {
            for j in 54..=65 {
                im.put_pixel(i, j, Luma([0]));
                im.put_pixel(i + 60, j + 60, Luma([0]));
            }
        }
        let p = |x: u32, y: u32| [(x as f64 + 0.5) / 0.9, (y as f64 + 0.5) / 0.9];
        let mut src = json!([
            [1500, 2000],
            [
                ["line", [p(18, 90), p(162, 90)]],
                ["line", [p(90, 18), p(90, 162)]]
            ],
            [["a", p(53, 53), p(63, 67)], ["b", p(113, 113), p(123, 127)]]
        ]);
        let read = |k, img: &GrayImage, s: &Value| {
            measure(
                k,
                &s.to_string(),
                [1350, 1800],
                [0, 0, 180, 180],
                &bytes(img),
            )
        };
        let result = read(Task::Pair, &im, &src).expect("two opposite sectors");
        let d: Value = serde_json::from_str(result["diagram"].as_str().unwrap()).unwrap();
        assert_eq!(d["angles"].as_array().unwrap().len(), 2);
        assert_eq!(d["lines"].as_array().unwrap().len(), 2);
        assert!(task("extend a line").is_none());
        assert!(read(Task::Measure, &im, &src).is_none());
        src[2][0][0] = json!("30°");
        assert!(read(Task::Measure, &im, &src).is_some());
        assert!(read(Task::Missing, &im, &src).is_some());
        src[2][0][0] = json!("a");
        let mut bad = src.clone();
        bad[1][0][1][0] = json!(p(0, 90));
        assert!(read(Task::Pair, &im, &bad).is_none());
        src[2]
            .as_array_mut()
            .unwrap()
            .push(json!(["!", [-10., 40.], [2., 55.]]));
        assert!(read(Task::Pair, &im, &src).is_some());
        im.put_pixel(1, 43, Luma([0]));
        assert!(read(Task::Pair, &im, &src).is_none());
        im.put_pixel(1, 43, Luma([255]));
        for i in 20..=52 {
            im.put_pixel(i, 90, Luma([255]));
        }
        assert!(read(Task::Pair, &im, &src).is_none());
    }

    fn trajectory(arrow: bool) -> GrayImage {
        let mut body = String::from(
            r##"<rect x="9" y="169" width="562" height="10" stroke="#bbb" fill="#eee" stroke-width="1.8"/>"##,
        );
        // A synthetic throw, including an independent launch arrow.
        body.push_str(
            r#"<line x1="98" y1="166" x2="138" y2="115" stroke="black" stroke-width="3"/>"#,
        );
        if arrow {
            body.push_str(r#"<polygon points="138,115 118,127 132,137"/>"#);
        }
        for dx in [
            -142, -126, -109, -72, -54, -34, -16, 16, 34, 54, 72, 109, 126, 142, 158, 173, 185,
        ] {
            let p = |t: i32| (290 + t, 24. + (t as f64 / 16.).powi(2));
            let (x, y) = p(dx - 5);
            let (u, v) = p(dx + 5);
            body.push_str(&format!(
                r#"<line x1="{x}" y1="{y}" x2="{u}" y2="{v}" stroke="black" stroke-width="1.8"/>"#
            ));
        }
        for (dx, ch) in [(-90, "P"), (0, "M"), (90, "T")] {
            let x = 290 + dx;
            let y = 24. + (dx as f64 / 16.).powi(2);
            body.push_str(&format!(r#"<circle cx="{x}" cy="{y}" r="7"/><text x="{x}" y="{}" text-anchor="middle" font-size="27">{ch}</text>"#,y+33.));
        }
        page(&body, 582, 193)
    }

    #[test]
    fn preserve_the_path_and_decline_unexplained_ink() {
        let image = trajectory(true);
        let alt =
            "Dashed parabolic trajectory from a launch arrow above ground with points P, M and T";
        let params = worksheet_trajectory::measure(alt, &bytes(&image)).unwrap();
        let drawing: Value = serde_json::from_str(params["diagram"].as_str().unwrap()).unwrap();
        assert_eq!(drawing["labels"][0]["text"], "P");
        assert_eq!(drawing["labels"][2]["text"], "T");
        assert_eq!(drawing["points"].as_array().unwrap().len(), 3);
        assert_eq!(drawing["segments"].as_array().unwrap().len(), 18);
        assert!(crate::figure_agent::render_png("geometry-diagram", &params).is_ok());
        assert!(
            worksheet_trajectory::measure(&alt.replace("P, M", "M, P"), &bytes(&image)).is_none()
        );
        assert!(worksheet_trajectory::measure(alt, &bytes(&trajectory(false))).is_none());
        let mut wrong = image.clone();
        for y in 12..=16 {
            for x in 400..=410 {
                wrong.put_pixel(x, y, Luma([0]));
            }
        }
        assert!(worksheet_trajectory::measure(alt, &bytes(&wrong)).is_none());
    }

    fn box_image(stride: u32) -> GrayImage {
        let mut body = String::from(
            r#"<path d="M 82 26 V 54 M 82 40 H 162 M 162 16 H 322 V 64 H 162 Z M 222 16 V 64 M 322 40 H 362 M 362 26 V 54 M 26 100 H 538" fill="none" stroke="black" stroke-width="2"/>"#,
        );
        for i in 0..=12 {
            let x = 42 + 40 * i;
            body.push_str(&format!(
                r#"<path d="M {x} 92 V 108" stroke="black" stroke-width="2"/>"#
            ));
            if i % stride == 0 {
                body.push_str(&format!(
                    r#"<text x="{}" y="135" text-anchor="middle">{}</text>"#,
                    x, i
                ));
            }
        }
        page(&body, 564, 150)
    }
    #[test]
    fn preserve_tick_stride_and_half_ticks_and_decline_damaged_scales() {
        let alt = "Box-and-whisker plot above a number line labeled from 0 to 12 in steps of 1";
        let im = box_image(1);
        let read = |s: &str, im: &GrayImage| worksheet_box::measure(s, &bytes(im));
        let (id, params) = read(alt, &im).expect("five marks and every number");
        assert_eq!(id, "box-plot");
        assert_eq!(params["summary"], "1, 3, 4.5, 7, 8");
        assert_eq!(params["left_end"], "None");
        assert_eq!(params["axis_step"], 1);
        assert!(crate::figure_agent::render_png(id, &params).is_ok());
        let every_third = box_image(3);
        let (id, params) = read(&alt.replace("steps of 1", "steps of 3"), &every_third).unwrap();
        assert_eq!(id, "geometry-diagram");
        assert!(crate::figure_agent::render_png(id, &params).is_ok());
        assert!(read(alt, &every_third).is_none());
        for s in [
            alt.replace("0 to 12", "1 to 13"),
            alt.replace("0 to 12", "-1 to 11"),
            alt.replace("0 to 12", "0 to 13"),
            alt.replace("0 to 12", "0.5 to 12.5"),
            alt.replace("0 to 12", "0 to 24")
                .replace("steps of 1", "steps of 2"),
        ] {
            assert!(read(&s, &im).is_none());
        }
        for (x, y) in [(82, 25), (222, 16), (41, 92), (360, 115), (75, 99)] {
            let mut bad = im.clone();
            for yy in y..y + 24 {
                for xx in x - 5..x + 5 {
                    bad.put_pixel(xx, yy, Luma([255]));
                }
            }
            assert!(read(alt, &bad).is_none(), "{x} {y}");
        }
        let mut bad = im.clone();
        for j in 34..=40 {
            bad.put_pixel(275, j, Luma([0]));
        }
        assert!(read(alt, &bad).is_none());
    }
}
