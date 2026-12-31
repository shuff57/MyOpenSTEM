// Include in the patched verSHion ai module for cargo test --lib studio_boxes.
#[cfg(test)]
mod studio_boxes {
    use super::*;

    fn normalize(boxes: Value) -> (Value, bool) {
        let img = image::GrayImage::new(1200, 1600);
        let mut bytes = std::io::Cursor::new(Vec::new());
        img.write_to(&mut bytes, image::ImageFormat::Png).unwrap();
        let questions: Vec<_> = boxes
            .as_array()
            .unwrap()
            .iter()
            .map(|b| json!({"figure":{"box":b,"alt":"retain this"},"label":"1"}))
            .collect();
        let raw = json!({"bank":{"questions":questions}}).to_string();
        let (out, changed) = normalize_page_boxes(raw.clone(), bytes.get_ref());
        if !changed {
            assert_eq!(raw, out);
        }
        (serde_json::from_str(&out).unwrap(), changed)
    }

    #[test]
    fn scale_both_axes_and_preserve_labels() {
        let (out, changed) = normalize(json!([[80, 120, 400, 600], [1200, 600, 1520, 1140]]));
        assert!(changed);
        assert_eq!(
            out["bank"]["questions"][0]["figure"]["box"],
            json!([50, 100, 250, 500])
        );
        assert_eq!(
            out["bank"]["questions"][1]["figure"]["box"],
            json!([750, 500, 950, 950])
        );
        assert_eq!(out["bank"]["questions"][0]["figure"]["alt"], "retain this");
    }

    #[test]
    fn leave_uncertain_or_normalized_coordinates_for_review() {
        for boxes in [
            json!([[0, 50, 400, 1000], [750, 500, 1000, 950]]),
            json!([[0.1, 0.1, 0.5, 0.5], [0.5, 0.5, 0.9, 0.9]]),
            json!([[1100, 20, 1200, 60]]),
            json!([[0, 50, 400, 600], [1100, 500, 1800, 950]]),
            json!([[0, 50, 400, 600], [1100, 500, 1000, 950]]),
            json!([[0, 50, 400, 600], [1100, 500, null, 950]]),
            json!([[0, 50, 400, 600], [1100, 500, 1200]]),
        ] {
            assert!(!normalize(boxes).1);
        }
    }

    #[test]
    #[ignore = "requires the private baseline scan and original model response"]
    fn replay_geometry() {
        let root = std::path::PathBuf::from(std::env::var_os("STUDIO_BASELINE").unwrap());
        let bytes =
            std::fs::read(root.join("pages/geometry-similar-triangles/page-03.png")).unwrap();
        let trace: Value = serde_json::from_slice(
            &std::fs::read(root.join("live/documents/geometry-similar-triangles/store/trace.json"))
                .unwrap(),
        )
        .unwrap();
        let raw = trace["pages"][2]["raw_reply"].as_str().unwrap();
        let original = crate::ditto::import_text(raw, Some(&bytes), 3, "converted").unwrap();
        assert_eq!(original.doc.questions.len(), 6);
        let (fixed, changed) = normalize_page_boxes(raw.to_owned(), &bytes);
        assert!(changed);
        let result = crate::ditto::import_text(&fixed, Some(&bytes), 3, "converted").unwrap();
        assert_eq!(result.doc.questions.len(), 8);
        assert_eq!(result.figures, 8);
    }
}

#[cfg(test)]
mod studio_boxes_cache {
    use super::*;
    use std::fs;

    #[test]
    fn editable_replay_requires_matching_pixels_context_and_settings() {
        let root = std::env::temp_dir().join(format!("studio-cache-{}",std::process::id()));
        fs::create_dir_all(&root).unwrap();
        let mut cases = vec![(vec![1,2,3],"Plot.".to_owned(),"1".to_owned(),json!({
            "id":"coordinate-grid","params":{"xmin":-5,"xmax":5,"equations":""}
        }))];
        if let Ok(fixture) = std::env::var("STUDIO_TERRA") {
            let dir = std::path::PathBuf::from(fixture);
            for name in ["graph-q1","slope-q1","hooke-spring-a"] {
                let d:Value = serde_json::from_slice(&fs::read(dir.join(format!("{name}-spec.json"))).unwrap()).unwrap();
                cases.push((fs::read(dir.join(d["source_crop"].as_str().unwrap())).unwrap(),
                    d["prompt"].as_str().unwrap().into(),d["printed_label"].as_str().unwrap().into(),d["figure"].clone()));
            }
        }
        for (crop,stem,label,fig) in cases {
            let mut cfg = AiCfg::default();
            let key = worksheet_cache::key(&root,&crop,&stem,Some(&label),None,&cfg);
            let (spec,png) = crate::figure_agent::render_png(fig["id"].as_str().unwrap(),&fig["params"]).unwrap();
            worksheet_cache::save(&key,&spec,&png);
            if spec.id=="spring" {
                assert!(worksheet_cache::loses_labels(&spec));
                assert!(worksheet_cache::load(&key,2,None).is_none());
                continue;
            }
            let (result,trace) = worksheet_cache::load(&key,2,None).expect("verified redraw");
            assert!(trace.accepted && trace.question_index==2 && result.unwrap().1==spec);
            assert_ne!(key,worksheet_cache::key(&root,&crop,"changed",Some(&label),None,&cfg));
            assert_ne!(key,worksheet_cache::key(&root,b"other",&stem,Some(&label),None,&cfg));
            assert_ne!(key,worksheet_cache::key(&root,&crop,&stem,None,None,&cfg));
            cfg.model.push_str("-other");
            assert_ne!(key,worksheet_cache::key(&root,&crop,&stem,Some(&label),None,&cfg));
            worksheet_cache::save(&key,&spec,b"changed");
            assert!(worksheet_cache::load(&key,2,None).is_none());
            fs::write(&key,b"corrupt").unwrap();
            assert!(worksheet_cache::load(&key,2,None).is_none());
        }
        fs::remove_dir_all(root).unwrap();
    }
}

#[cfg(not(target_arch = "wasm32"))]
#[test]
fn studio_redraw_retries_fit_the_active_page() {
    use std::time::{Duration, Instant};
    let jobs = [0, 1].map(|question| RedrawJob {
        question,
        choice: None,
        crop: Vec::new(),
        context: String::new(),
        printed_label: None,
        label: question.to_string(),
    });
    let results = [
        ((None, crashed_redraw(&jobs[0])), 160.0),
        ((None, crashed_redraw(&jobs[1])), 45.0),
    ];
    let eligible = || failed_retries(&jobs, &results, 210.0, RETRY_PAGE_BUDGET_SECS);
    assert_eq!(eligible(), [0, 1]);
    {
        // A short document page has 120 seconds left. Its slow redraw should
        // keep the first attempt's crop, while the faster one can still retry.
        let end = Instant::now() + Duration::from_secs(120);
        let _guard = CallDeadline(CALL_DEADLINE.with(|d| d.replace(Some(end))));
        assert_eq!(eligible(), [1]);
        assert!(failed_retries(&jobs, &results, 210.0, 240.0).is_empty());
        assert!(call_timeout().unwrap() > Duration::from_secs(100));
    }
    assert_eq!(eligible(), [0, 1]);
}
