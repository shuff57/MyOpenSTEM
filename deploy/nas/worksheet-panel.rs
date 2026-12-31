// Join only a complete, independently measured two-by-two letter bank.
// Do this before scope review. The new shared figure is checked in the
// usual review sheet, and is still redrawn normally on any discrepancy.
mod worksheet_panel {
    use super::{Kind, Question};
    use serde_json::{Value, json};
    const ALT: &str = "Four labelled line drawings arranged A and B above C and D";

    fn panel(page: usize) -> Option<Value> {
        if page != 1 || crate::env_var("VERSHION_WORKSHEET_REFERENCES").as_deref() != Ok("1") {
            return None;
        }
        let input = crate::env_var("VERSHION_WORKSHEET_CHOICE_PANEL").ok()?;
        if input.len() > 24000 {
            return None;
        }
        serde_json::from_str(&input).ok()
    }
    fn name(index: usize) -> String {
        format!("Diagram {}", char::from(b'A' + index as u8))
    }

    pub(super) fn group(raw: &str, page: usize) -> Option<String> {
        let sheet = panel(page)?;
        let mut doc = crate::ditto::json_object(raw)?;
        change(&mut doc, &sheet)?;
        Some(doc.to_string())
    }
    fn change(doc: &mut Value, sheet: &Value) -> Option<()> {
        let label = sheet["number"].as_str()?;
        let areas = sheet["regions"].as_array()?;
        let row = doc.pointer_mut("/bank/questions")?.as_array_mut()?;
        let mut entries = row.iter_mut().filter(|v| v["label"] == label);
        let q = entries.next()?;
        let boxes = q["choices"].as_array()?;
        if entries.next().is_some()
            || label.is_empty()
            || areas.len() != 4
            || boxes.len() != 4
            || q["type"] != "multiple-choice"
            || !q["figure"].is_null()
            || !q["parts"].is_null()
            || super::drawing_task(q["stem"].as_str()?)
        {
            return None;
        }
        let mut answers = vec![];
        for (i, choice) in boxes.iter().enumerate() {
            if choice["correct"] != false
                || choice["text"].as_str()?.trim() != ""
                || choice
                    .as_object()?
                    .keys()
                    .any(|key| !matches!(key.as_str(), "correct" | "text" | "figure"))
            {
                return None;
            }
            let region: [u32; 4] = serde_json::from_value(areas[i].clone()).ok()?;
            let bounds: [u32; 4] = serde_json::from_value(choice["figure"]["box"].clone()).ok()?;
            if bounds[0] >= bounds[2]
                || bounds[1] >= bounds[3]
                || bounds
                    .iter()
                    .zip(region)
                    .any(|(u, v)| *u > 1000 || u.abs_diff(v) > 12)
            {
                return None;
            }
            answers.push(json!({"correct":false,"text":name(i)}));
        }
        q["choices"] = Value::Array(answers);
        q["figure"] = json!({"box":sheet["box"],"alt":ALT});
        Some(())
    }
    pub(super) fn candidate(q: &Question) -> bool {
        matches!(&q.kind,Kind::Mc{answers} if answers.len()==4 && answers.iter().enumerate().all(|(i,a)|
            !a.correct && a.image.is_none() && a.figure.is_none() && a.text==name(i)))
    }
    pub(super) fn params(
        alt: &str,
        label: &str,
        size: [u32; 2],
        rect: [u32; 4],
        page: usize,
    ) -> Option<Value> {
        if alt != ALT {
            return None;
        }
        let sheet = panel(page)?;
        if sheet["number"] != label {
            return None;
        }
        let [t, l, b, r]: [u32; 4] = serde_json::from_value(sheet["box"].clone()).ok()?;
        let [w, h] = size;
        let expected = [l * w / 1000, t * h / 1000, r * w / 1000, b * h / 1000];
        if !covers_panel(expected, rect) {
            return None;
        }
        sheet.get("params").cloned()
    }

    // ditto::connected_crop_bounds normally adds four paper pixels.
    // Allow that margin outwards only, never clipped art or a larger
    // extension that could be connected to unmeasured marks.
    fn covers_panel(expected: [u32; 4], rect: [u32; 4]) -> bool {
        expected
            .into_iter()
            .zip(rect)
            .enumerate()
            .all(|(i, (a, b))| {
                let margin = if i < 2 {
                    a.checked_sub(b)
                } else {
                    b.checked_sub(a)
                };
                matches!(margin, Some(0..=4))
            })
    }

    #[cfg(test)]
    mod studio_panel {
        use super::*;
        #[test]
        fn allow_only_the_outward_paper_border() {
            let bounds = [110, 50, 574, 200];
            assert!(covers_panel(bounds, [106, 48, 578, 204]));
            assert!(covers_panel(bounds, bounds));
            assert!(!covers_panel(bounds, [111, 50, 574, 200]));
            assert!(!covers_panel(bounds, [110, 50, 571, 200]));
            assert!(!covers_panel(bounds, [105, 50, 574, 200]));
        }

        #[test]
        fn a_shared_diagram_requires_all_printed_choices_in_order() {
            let areas = json!([
                [210, 120, 278, 211],
                [210, 534, 278, 656],
                [298, 120, 363, 213],
                [298, 533, 363, 651]
            ]);
            let sheet = json!({"number":"5","regions":areas,"box":[205,75,370,670]});
            let choices = areas
                .as_array()
                .unwrap()
                .iter()
                .map(|a| json!({"text":"","correct":false,"figure":{"box":a}}))
                .collect::<Vec<_>>();
            let raw = json!({"bank":{"questions":[{"type":"multiple-choice","stem":"Which line drawing shows a closed figure?","label":"5","choices":choices}]}});
            let mut doc = raw.clone();
            change(&mut doc, &sheet).unwrap();
            assert_eq!(doc["bank"]["questions"][0]["figure"]["box"], sheet["box"]);
            assert_eq!(
                doc["bank"]["questions"][0]["choices"][2]["text"],
                "Diagram C"
            );
            for (key, v) in [
                ("text", json!("red")),
                ("correct", json!(true)),
                ("figure", choices[1]["figure"].clone()),
            ] {
                let mut bad = raw.clone();
                bad["bank"]["questions"][0]["choices"][0][key] = v;
                assert!(change(&mut bad, &sheet).is_none());
            }
        }
    }
}
