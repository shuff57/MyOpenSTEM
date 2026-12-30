// Lossless round trips of visible, embedded worksheet diagrams. Captions,
// printed values and crop observations only propose a set of controls. The
// editor must reproduce every RGB pixel of the original, allowing only a
// different white margin. No question or answer is verified here.
mod printed_exports {
    use super::{AiCfg, Kind, Question, SourceBoxReviewTrace, SourceItem, cached, confirmed};
    use crate::model::FigureSpec;
    use image::RgbImage;
    use serde_json::{Value, json};

    fn ink(img: &RgbImage) -> Option<[u32; 4]> {
        let (mut l, mut t, mut r, mut b) = (img.width(), img.height(), 0, 0);
        for (x, y, p) in img.enumerate_pixels() {
            if p.0 == [255; 3] {
                continue;
            }
            l = l.min(x);
            t = t.min(y);
            r = r.max(x + 1);
            b = b.max(y + 1);
        }
        (r > l && b > t).then_some([l, t, r, b])
    }

    fn print_rgb(rendered: &[u8]) -> Option<RgbImage> {
        let mut rgba = image::load_from_memory(rendered).ok()?.into_rgba8();
        for p in rgba.pixels_mut() {
            let a = u32::from(p[3]);
            for c in &mut p.0[..3] {
                // The PDF export composites onto white at the nearest
                // 8-bit channel value, including partial edge pixels.
                *c = ((u32::from(*c) * a + 255 * (255 - a) + 127) / 255) as u8;
            }
        }
        Some(image::DynamicImage::ImageRgba8(rgba).into_rgb8())
    }

    fn same(source: &RgbImage, bounds: [u32; 4], rendered: &[u8]) -> Option<()> {
        let student = print_rgb(rendered)?;
        let [x, y, r, b] = ink(&student)?;
        let [l, t, right, bottom] = bounds;
        if right - l != r - x || bottom - t != b - y {
            return None;
        }
        let rows = |img: &RgbImage, x: u32, y: u32| {
            let start = ((y * img.width() + x) * 3) as usize;
            start..start + (right - l) as usize * 3
        };
        for j in 0..b - y {
            if source.as_raw()[rows(source, l, t + j)] != student.as_raw()[rows(&student, x, y + j)]
            {
                return None;
            }
        }
        Some(())
    }

    fn original(crop: [u32; 4], manifest: &str) -> Option<(RgbImage, [u32; 4])> {
        if manifest.len() > 1024 {
            return None;
        }
        let rows: Vec<[u32; 5]> = serde_json::from_str(manifest).ok()?;
        let [left, top, right, bottom] = crop;
        let mut hits = rows
            .iter()
            .filter(|[_, l, t, r, b]| *l < right && *t < bottom && *r > left && *b > top);
        let &[index, l, t, r, b] = hits.next()?;
        if hits.next().is_some() || index >= 10 || r > 1800 || b > 1800 || l >= r || t >= b {
            return None;
        }
        let data = std::fs::read(format!("picture-{index}.png")).ok()?;
        if data.len() > 1_200_000 {
            return None;
        }
        let img = image::load_from_memory(&data).ok()?.to_rgb8();
        let bounds @ [x1, y1, x2, y2] = ink(&img)?;
        let (w, h) = img.dimensions();
        let sx = f64::from(r - l) / f64::from(w);
        let sy = f64::from(b - t) / f64::from(h);
        // The page comparison covered all ink. Require the confirmed
        // question crop to contain it too, with no second picture.
        if (sx - sy).abs() > 0.02
            || f64::from(x1.min(w - x2)) * sx < 1.0
            || f64::from(y1.min(h - y2)) * sy < 1.0
            || f64::from(l) + f64::from(x1) * sx < f64::from(left)
            || f64::from(t) + f64::from(y1) * sy < f64::from(top)
            || f64::from(l) + f64::from(x2) * sx > f64::from(right)
            || f64::from(t) + f64::from(y2) * sy > f64::from(bottom)
        {
            return None;
        }
        Some((img, bounds))
    }

    // Copy only short, printed fields from a single positive scope result.
    fn legend(review: &SourceBoxReviewTrace, index: usize) -> Option<&str> {
        let key = review
            .original_boxes
            .as_array()?
            .iter()
            .find(|e| e["index"] == index)?["key"]
            .as_str()?;
        let [stage] = review.stages.as_slice() else {
            return None;
        };
        let [reply] = stage.replies.as_slice() else {
            return None;
        };
        let row = reply
            .pointer("/result/figures")?
            .as_array()?
            .iter()
            .find(|e| e["key"] == key)?;
        if row["complete"] != true || row["problems"] != json!([]) {
            return None;
        }
        row.pointer("/boundary_evidence/outer_ink/evidence")?
            .as_str()
    }

    fn note<'a>(evidence: &'a str, tag: &str) -> Option<&'a str> {
        let (s, rest) = evidence.split_once(tag)?.1.split_once(']')?;
        (!rest.contains(tag) && s.len() < 250 && !s.contains(['[', '\n', '\r'])).then_some(s.trim())
    }

    fn earth(alt: &str, evidence: &str) -> Option<(&'static str, Value)> {
        let title = note(evidence, "[title=")?;
        if title.chars().count() > 60 {
            return None;
        }
        let mut controls = json!({"title":title,"style":"Print","show_answers":false});
        if alt.contains("rock cycle") && alt.contains("process") {
            controls["cycle"] = json!("Rock cycle");
            controls["hide"] = json!("Process labels");
            controls["extras"] = json!(false);
            return Some(("earth-cycles", controls));
        }
        let layers: Vec<_> = note(evidence, "[layers=")?
            .split('|')
            .map(str::trim)
            .collect();
        if !(2..=6).contains(&layers.len())
            || layers.iter().any(|s| {
                s.is_empty()
                    || s.chars().count() > 24
                    || !s.chars().all(|c| c.is_alphabetic() || c == ' ' || c == '-')
            })
        {
            return None;
        }
        controls["layers"] = json!(layers.join("\n"));
        controls["dyke"] = json!(alt.contains("dyke") || alt.contains("dike"));
        controls["structure"] = json!(if alt.contains("fault") {
            "Faulted layers"
        } else if alt.contains("fold") || alt.contains("anticline") {
            "Folded layers (anticline)"
        } else if alt.contains("tilt") {
            "Tilted layers"
        } else {
            "Flat layers"
        });
        Some(("strata", controls))
    }

    fn soil(q: &Question) -> Option<Value> {
        let Kind::Multipart { parts } = &q.kind else {
            return None;
        };
        if !(1..=2).contains(&parts.len()) {
            return None;
        }
        let mut params = json!({"style":"Print","show_answers":false,"task":"Classify a sample",
            "grid":true,"guides":false,"region_labels":"Names where they fit","show_worked":true});
        for (i, part) in parts.iter().enumerate() {
            let text = part.stem.to_lowercase();
            let mut sum = 0;
            for name in ["sand", "silt", "clay"] {
                let value = text
                    .split_once(&format!("{name} "))?
                    .1
                    .split_once('%')?
                    .0
                    .trim();
                let n = value.parse::<u32>().ok()?;
                if n > 100 {
                    return None;
                }
                sum += n;
                params[format!("{name}{}", if i == 0 { "" } else { "2" })] = json!(value);
            }
            if sum != 100 {
                return None;
            }
        }
        Some(params)
    }

    fn masses(text: &str) -> Vec<String> {
        text.split(" kg")
            .collect::<Vec<_>>()
            .split_last()
            .map(|(_, spans)| {
                spans
                    .iter()
                    .filter_map(|s| s.split_whitespace().next_back())
                    .filter(|s| {
                        s.len() <= 10
                            && s.chars().all(|c| c.is_ascii_digit() || c == '.')
                            && s.parse::<f64>().is_ok()
                    })
                    .map(|s| format!("{s} kg"))
                    .collect()
            })
            .unwrap_or_default()
    }

    fn mechanics(alt: &str) -> Option<(&'static str, Value)> {
        let labels = masses(alt);
        if alt.contains("atwood") && labels.len() == 2 {
            return Some((
                "pulley",
                json!({"setup":"Atwood","l_lab":labels[0],"r_lab":labels[1],
                "tension":alt.contains("tension"),"accel":if alt.contains("acceleration") {"Right falls"}else{"None"}}),
            ));
        }
        if (alt.contains("ramp") || alt.contains("inclined plane")) && labels.len() == 1 {
            let angle = alt
                .split_once('°')?
                .0
                .split_whitespace()
                .next_back()?
                .parse::<u32>()
                .ok()?;
            let friction = alt.contains("f_f") || alt.contains("friction");
            return Some((
                "inclined-plane",
                json!({"angle":angle,"ang_lab":format!("{angle}°"),"obj_lab":labels[0],
                "surface":if friction{"Rough"}else{"Smooth"},"friction":if friction{"Up the ramp"}else{"None"},
                "gravity":alt.contains("f_g"),"normal":alt.contains("f_n")}),
            ));
        }
        None
    }

    // Find the two perpendicular shafts of a four-force block. Lengths
    // come from the tips and the block outline, never from the magnitudes.
    fn block(img: &RgbImage, alt: &str) -> Option<Value> {
        let (w, h) = img.dimensions();
        if !(200..=1400).contains(&w) || !(200..=1400).contains(&h) {
            return None;
        }
        let dark = |x, y| img.get_pixel(x, y).0.iter().all(|&v| v < 128);
        let shaft = |vertical: bool| {
            let (n, m) = if vertical { (w, h) } else { (h, w) };
            let mut longest = 0;
            let mut span = None;
            for i in 0..n {
                let mut start = 0;
                for j in 0..m {
                    if !(if vertical { dark(i, j) } else { dark(j, i) }) {
                        start = j + 1;
                        continue;
                    }
                    if j + 1 - start > longest {
                        longest = j + 1 - start;
                        span = Some((i, start, j));
                    }
                }
            }
            span.filter(|_| longest > 140)
        };
        let (x, t, b) = shaft(true)?;
        let (y, l, r) = shaft(false)?;
        if x < l + 70 || y < t + 70 || x + 70 > r || y + 70 > b {
            return None;
        }
        let edge = |xs: std::ops::Range<u32>| {
            let mut line = xs
                .skip_while(|&i| !dark(i, y + 12))
                .take_while(|&i| dark(i, y + 12));
            let first = line.next()?;
            let last = line.last()?;
            (last - first < 6).then_some(f64::from(first + last) * 0.5)
        };
        // 76 x 56 unit block at 100%, 1.5 pixels per drawing unit.
        let size = ((edge(x + 20..r)? - edge(l..x - 20)?) * 100.0 / 114.0).round();
        if !(50.0..=200.0).contains(&size) {
            return None;
        }
        let mut p = json!({"body":"Block","body_size":size as u32,"n":4});
        for (i, (dir, pixels, half)) in [
            ("down", b - y, 28.0),
            ("up", y - t, 28.0),
            ("right", r - x, 38.0),
            ("left", x - l, 38.0),
        ]
        .iter()
        .enumerate()
        {
            let tag = format!(" n {dir}");
            let (prefix, suffix) = alt.split_once(&tag)?;
            if suffix.contains(&tag) {
                return None;
            }
            let label = prefix.split_whitespace().next_back()?;
            if label.len() > 10
                || !label.chars().all(|c| c.is_ascii_digit() || c == '.')
                || !label.parse::<f64>().ok()?.is_finite()
            {
                return None;
            }
            let len = ((f64::from(*pixels) / 1.5 - half * size / 100.0 - 20.0) / 70.0 * 20.0)
                .round()
                / 20.0;
            if !(0.25..=2.0).contains(&len) {
                return None;
            }
            p[format!("f{}_len", i + 1)] = json!(len);
            p[format!("f{}_lab", i + 1)] = json!(format!("{label} N"));
        }
        Some(p)
    }

    // Instrument layout in the figure editor's exported coordinates. Only
    // try a reading when the header and a single red pointer are visible.
    fn spring(img: &RgbImage, [l, t, r, b]: [u32; 4]) -> Option<Value> {
        if r - l < 350 || b - t < 970 {
            return None;
        }
        let cap = match img.get_pixel(l + 100, t + 37).0 {
            [244, 166, 200] => 1.0,
            [108, 193, 138] => 5.0,
            [201, 154, 106] => 10.0,
            [228, 106, 106] => 20.0,
            [242, 201, 76] => 50.0,
            _ => return None,
        };
        let mut red = (t + 218..=t + 943).filter(|&y| {
            [114, 140, 170]
                .into_iter()
                .all(|x| img.get_pixel(l + x, y).0 == [192, 57, 43])
        });
        let first = red.next()?;
        let last = red.last().unwrap_or(first);
        if last - first > 2 {
            return None;
        }
        // The 1.5x export has 31 px above the ring. The dial runs from
        // y=167 to 648 in the editable figure.
        let relative = ((f64::from(first + last + 1 - 2 * t) / 2.0 + 31.0) / 1.5 - 167.0) / 481.0;
        let reading = (relative * cap * 100.0).round() / 100.0;
        if !(0.0..=cap).contains(&reading) {
            return None;
        }
        Some(
            json!({"cap":format!("{cap} N"),"reading":reading,"minor":"Tenths","hook":"Block",
            "view":"Instrument and magnifier","answer":false}),
        )
    }

    // Render from the *saved* controls. A coerced value, omitted label or
    // any difference in the visible content falls back to ordinary review.
    fn exact(
        img: &RgbImage,
        bounds: [u32; 4],
        id: &str,
        params: &Value,
    ) -> Option<(FigureSpec, Vec<u8>)> {
        let (spec, png) = crate::figure_agent::render_png(id, params).ok()?;
        if ["answer", "show_answers"]
            .iter()
            .any(|key| spec.params.get(*key).is_some_and(|v| v != false))
        {
            return None;
        }
        let def = crate::figures::registry()
            .into_iter()
            .find(|d| d.id == id)?;
        let controls = crate::figures::spec::params_from_spec(&def, &spec);
        let svg = def.svg(&controls);
        crate::figures::science::validate_output(id, &controls, &svg).ok()?;
        let export = crate::figures::figure_png(id, &controls, &svg, 1.5).ok()?;
        if same(img, bounds, &export).is_none() {
            // A desktop export may predate the automatic extra margin
            // for long force labels. Match that exact export too. The
            // student still gets the padded canvas and complete labels.
            if id != "free-body-diagram" {
                return None;
            }
            let original = crate::figures::physics::block_export(&controls);
            same(img, bounds, &crate::figures::to_png(&original, 1.5).ok()?)?;
        }
        Some((spec, png))
    }

    pub(super) fn recover(
        items: &[SourceItem],
        index: usize,
        q: &mut Question,
        review: Option<&SourceBoxReviewTrace>,
        crop: &[u8],
        cfg: &AiCfg,
        page_no: usize,
    ) -> Option<super::super::FigureImportTrace> {
        if page_no != 1 || crop.is_empty() || q.figure.is_some() {
            return None;
        }
        let manifest = crate::env_var("VERSHION_WORKSHEET_PICTURES").ok()?;
        let Kind::Multipart { parts } = &q.kind else {
            return None;
        };
        if parts.is_empty() || parts.iter().any(|part|
            !matches!(&part.kind, crate::model::PartKind::Short { sample } if sample.trim().is_empty())
            || super::drawing_task(&part.stem)) {return None;}
        let review = review?;
        let (source, alt) = confirmed(
            items,
            index,
            &review.confirmed_indices,
            &review.original_boxes,
        )?;
        if !review.applied
            || !review.declared_complete
            || !review.issues_after.is_empty()
            || review.error.is_some()
            || cached(crop, q, source, cfg)
            || source
                .directions
                .as_ref()
                .is_some_and(|d| super::drawing_task(&d.text))
        {
            return None;
        }
        let page = crate::store::pending_crop_source(&q.id)?;
        if page.crop != q.image.as_ref()?.file || page.page.width.max(page.page.height) != 1800 {
            return None;
        }
        let (img, bounds) = original(page.rect, &manifest)?;
        let a = alt.to_lowercase();
        let (id, mut params) = if a.contains("soil texture") {
            ("soil-texture", soil(q)?)
        } else if a.contains("rock cycle") || a.contains("rock layer") || a.contains("strata") {
            earth(&a, legend(review, source.index)?)?
        } else if a.contains("spring scale") && a.contains("block") {
            ("spring-scale", spring(&img, bounds)?)
        } else if a.contains("free-body") && a.contains("block") {
            ("free-body-diagram", block(&img, &a)?)
        } else {
            mechanics(&a)?
        };
        let mut candidates = Vec::new();
        if matches!(id, "strata" | "earth-cycles" | "soil-texture") {
            for size in ["Large", "Medium", "Small"] {
                params["label_size"] = json!(size);
                candidates.push(params.clone());
            }
        } else {
            candidates.push(params.clone());
            if id == "pulley" && params["accel"] == "Right falls" {
                params["accel"] = json!("Left falls");
                candidates.push(params);
            } else if id == "inclined-plane" && params["friction"] == "Up the ramp" {
                params["friction"] = json!("Down the ramp");
                candidates.push(params);
            }
        }
        let (spec, png) = candidates.iter().find_map(|p| {
            std::panic::catch_unwind(|| exact(&img, bounds, id, p))
                .ok()
                .flatten()
        })?;
        super::attach(
            q,
            index,
            spec,
            &png,
            "Editable figure reproduced the original printed pixels. Source and answer checks still apply.",
        )
    }

    #[cfg(test)]
    mod studio_printed_exports {
        use super::*;
        use image::{ImageFormat, Rgb};

        fn rgb(png: &[u8]) -> RgbImage {
            print_rgb(png).unwrap()
        }

        #[test]
        fn match_only_white_margins() {
            let mut src = RgbImage::from_pixel(47, 35, Rgb([255; 3]));
            src.put_pixel(4, 3, Rgb([18, 7, 15]));
            src.put_pixel(37, 26, Rgb([3, 18, 99]));
            let bounds = ink(&src).unwrap();
            let mut padded = RgbImage::from_pixel(65, 60, Rgb([255; 3]));
            image::imageops::overlay(&mut padded, &src, 5, 7);
            let mut png = std::io::Cursor::new(Vec::new());
            padded.write_to(&mut png, ImageFormat::Png).unwrap();
            assert!(same(&src, bounds, png.get_ref()).is_some());
            src.put_pixel(20, 14, Rgb([255, 254, 255]));
            assert!(same(&src, bounds, png.get_ref()).is_none());
            assert!(same(&src, bounds, b"invalid").is_none());
            assert!(ink(&RgbImage::from_pixel(20, 20, Rgb([255; 3]))).is_none());
            assert!(original([0, 0, 50, 50], "[[4,1,1,43,43],[5,0,0,45,44]]").is_none());
            assert!(original([0, 0, 50, 50], "[[1,51,0,65,50]]").is_none());
        }

        #[test]
        fn measured_arrows_are_independent_of_the_printed_forces() {
            let def = crate::figures::registry()
                .into_iter()
                .find(|d| d.id == "free-body-diagram")
                .unwrap();
            let p = crate::figures::params_from_json(
                &def,
                &json!({"n":4,"body":"Block","body_size":80,
                "f1_lab":"6 N","f2_lab":"9 N","f3_lab":"8 N","f4_lab":"7 N",
                "f1_len":0.8,"f2_len":0.9,"f3_len":0.65,"f4_len":1.0}),
            );
            let img = rgb(&crate::figures::to_png(&def.svg(&p), 1.5).unwrap());
            let controls =
                block(&img, "block with 7 n left, 9 n up, 8 n right and 6 n down").unwrap();
            assert_eq!(controls["body_size"], 80);
            assert_eq!(controls["f3_len"], 0.65);
            assert_eq!(controls["f2_lab"], "9 N");
            assert!(block(&img, "block with 7 n left, 9 n up and 6 n down").is_none());
            assert!(block(&img, "7 n left, 9 n up, 8 n right, 6 n down, 3 n up").is_none());
        }

        #[test]
        fn require_a_complete_legend_and_exact_student_render() {
            assert!(earth("rock layers", "[title=A] [title=B] [layers=Mud|Clay]").is_none());
            assert!(earth("rock layers", "[title=A] [layers=Mud||Clay]").is_none());
            assert!(earth("folded rock layers", "[layers=Mud|Clay]").is_none());
            let (id, mut params) =
                earth("rock cycle with process labels", "[title=Rocks]").unwrap();
            params["label_size"] = json!("Large");
            let def = crate::figures::registry()
                .into_iter()
                .find(|d| d.id == id)
                .unwrap();
            let p = crate::figures::params_from_json(&def, &params);
            let img = rgb(&crate::figures::figure_png(id, &p, &def.svg(&p), 1.5).unwrap());
            let bounds = ink(&img).unwrap();
            let (spec, _) = exact(&img, bounds, id, &params).unwrap();
            assert_eq!(spec.params["show_answers"], false);
            params["title"] = json!("Rock");
            assert!(exact(&img, bounds, id, &params).is_none());
            params["title"] = json!("Rocks");
            params["show_answers"] = json!(true);
            assert!(exact(&img, bounds, id, &params).is_none());
        }
    }
}
