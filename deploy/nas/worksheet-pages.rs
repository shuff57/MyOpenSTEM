// Included in ai.rs. The first page of a multi-page drill establishes the
// directions. A later crop adjustment cannot supply or change those words.
#[derive(Default)]
struct WorksheetPageRead<'a> {
    ready: Option<Result<String, String>>,
    on_text: Option<&'a (dyn Fn(&str) + Sync)>,
    #[cfg(not(target_arch = "wasm32"))]
    started: Option<std::time::Instant>,
}

#[cfg(not(target_arch = "wasm32"))]
mod worksheet_pages {
    use super::*;
    use crate::ditto::DocContext;
    use std::time::Instant;

    // No crops or media writes. Only pages whose tasks stand on their own
    // without an image can supply the next page's instructions at this point.
    fn directions(raw: &str, first: &DocContext) -> Option<DocContext> {
        let v = crate::ditto::json_object(raw)?;
        let questions = v.pointer("/bank/questions")?.as_array()?;
        if !(2..=40).contains(&questions.len())
            || questions.iter().any(|q| {
                q["stem"].as_str().is_none_or(|s| s.trim().is_empty())
                    || !q["figure"].is_object()
                    || q["label"]
                        .as_str()
                        .is_none_or(|s| s.parse::<usize>().is_err())
            })
            || v.pointer("/report/unconverted")
                .is_some_and(|a| a.as_array().is_none_or(|a| !a.is_empty()))
        {
            return None;
        }
        let parsed = crate::ditto::import_text_in(raw, None, 1, "converted", Some(first)).ok()?;
        if parsed.items.len() != questions.len()
            || parsed.items.iter().enumerate().any(|(i, item)| {
                item.question_index != Some(i)
                    || item.status != "saved"
                    || item.reason.is_some()
                    || item.directions.is_none()
            })
        {
            return None;
        }
        let next = first.after_page(1, &parsed.items).with_trailing(1, raw);
        (!next.is_empty()).then_some(next)
    }

    pub(super) fn enabled() -> bool {
        crate::env_var("VERSHION_WORKSHEET_PAGE_OVERLAP").as_deref() == Ok("1")
            && crate::env_var("VERSHION_WORKSHEET_REFERENCES").as_deref() == Ok("1")
            && ["ANGLE_PATHS", "TRIANGLE_LABELS"].iter().any(|kind| {
                (1..=2).all(|page| {
                    crate::env_var(&format!("VERSHION_WORKSHEET_{kind}_{page}"))
                        .is_ok_and(|s| !s.is_empty())
                })
            })
    }

    pub(super) fn pair(
        pages: &[Vec<u8>],
        hint: &str,
        cfg: &AiCfg,
        first: &DocContext,
        progress: &(dyn Fn(usize, usize) + Sync),
    ) -> Vec<Result<Converted, String>> {
        let (one, pending) = std::thread::scope(|scope| {
            let (send, receive) = std::sync::mpsc::channel();
            let second = std::thread::Builder::new().spawn_scoped(scope, move || {
                let context = receive.recv().ok()?;
                let start = Instant::now();
                PAGE_STARTED.with(|s| s.set(Some(start)));
                let _limit = CallDeadline::for_page(start);
                let prompt = page_prompt(hint, Some(&context), 2);
                let result = block_on(transcribe_checked_async(
                    &pages[1],
                    "image/png",
                    &cfg.with_step("convert"),
                    &prompt,
                ));
                Some((context, start, result))
            });
            let notify = |raw: &str| {
                if let Some(next) = directions(raw, first) {
                    let _ = send.send(next);
                }
            };
            let one = block_on(convert_page_with_read(
                &pages[0],
                "image/png",
                hint,
                cfg,
                1,
                Some(first),
                WorksheetPageRead {
                    on_text: Some(&notify),
                    ..Default::default()
                },
            ));
            drop(send);
            progress(1, 2);
            let pending = match second {
                // No worker was started. The ordinary page pass still owns
                // the only request for page two.
                Err(_) => None,
                Ok(worker) => worker.join().unwrap_or_else(|_| {
                    Some((
                        first.clone(),
                        Instant::now(),
                        Err("The second page could not be read. Check the original pages.".into()),
                    ))
                }),
            };
            (one, pending)
        });
        let actual = one.as_ref().map_or_else(
            |_| first.clone(),
            |c| first.after_page(1, &c.items).with_trailing(1, &c.raw_reply),
        );
        // Never use a reply for a different context or repeat a failed call.
        // Start the page deadline at the original request, not at handoff.
        let read = match pending {
            Some((sent, start, result)) if sent == actual => WorksheetPageRead {
                ready: Some(result),
                started: Some(start),
                on_text: None,
            },
            Some(_) => WorksheetPageRead {
                ready: Some(Err(
                    "Page directions changed during figure review. Check the original pages."
                        .into(),
                )),
                ..Default::default()
            },
            None => WorksheetPageRead::default(),
        };
        let two = block_on(convert_page_with_read(
            &pages[1],
            "image/png",
            hint,
            cfg,
            2,
            Some(&actual),
            read,
        ));
        progress(2, 2);
        vec![one, two]
    }

    #[cfg(test)]
    mod studio_page_context {
        use super::*;
        use serde_json::json;

        #[test]
        fn project_only_complete_numbered_sections() {
            let first = DocContext {
                document: "practice".into(),
                directions: vec![],
            };
            let raw = json!({
                "format":"queshion/ditto","formatVersion":"0.1.0",
                "bank":{"name":"Angles","questions":[
                    {"id":"p","label":"1","stem":"Name the angle pair.","type":"short-answer",
                    "suggestedAnswer":"","figure":{"alt":"Angles A and B","box":[150,100,250,250]}},
                    {"id":"q","label":"2","stem":"Name the angle pair.","type":"short-answer",
                    "suggestedAnswer":"","figure":{"alt":"Angles C and D","box":[350,100,450,250]}}
                ]},
                "exams":[{"name":"Angles","sections":[{"title":"","instructions":"Name the angle pair."}],
                    "positions":[{"question":"p","section":0},{"question":"q","section":0}]}],
                "report":{"unconverted":[]}
            });
            let expected = directions(&raw.to_string(), &first).unwrap();
            assert!(!expected.is_empty());
            assert!(first.is_empty());
            let mut changed = raw.clone();
            changed["bank"]["questions"][0]["figure"]["box"] = json!([135, 80, 270, 260]);
            assert!(directions(&changed.to_string(), &first).as_ref() == Some(&expected));
            changed["exams"][0]["sections"][0]["instructions"] = json!("Find the missing angle.");
            assert!(directions(&changed.to_string(), &first).as_ref() != Some(&expected));
            for (path, value) in [
                ("/bank/questions/0/stem", json!(" ")),
                ("/bank/questions/1/label", json!("a")),
                ("/bank/questions/1/figure", json!(null)),
                ("/report/unconverted", json!(["missing"])),
            ] {
                let mut bad = raw.clone();
                *bad.pointer_mut(path).unwrap() = value;
                assert!(directions(&bad.to_string(), &first).is_none(), "{path}");
            }
        }
    }
}
