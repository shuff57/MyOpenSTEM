// Included in the pinned verSHion ai module. On an ordinary worksheet import
// keep the printed scale or leader lines for science illustrations. Measure
// blank coordinate grids locally using the original pixels.
// This only chooses whether to request a redraw. It cannot approve an image,
// a key, or a question, and the original crop still goes through Studio review.
#[cfg(not(target_arch = "wasm32"))]
mod worksheet_reference {
    use super::{AiCfg, SourceBoxReviewTrace, worksheet_cache};
    use crate::ditto::SourceItem;
    use crate::model::{Kind, Question};
    use serde_json::Value;

    include!("worksheet-triangle.rs");
    include!("worksheet-angles.rs");
    include!("worksheet-box.rs");
    include!("worksheet-panel.rs");
    include!("worksheet-trajectory.rs");
    include!("worksheet-venn.rs");
    include!("worksheet-exports.rs");
    pub(super) fn group_panel(raw: &str, page: usize) -> Option<String> {
        worksheet_panel::group(raw, page)
    }

    fn illustration(alt: &str) -> bool {
        let text = alt.to_ascii_lowercase();
        let words: Vec<_> = text
            .split(|c: char| !c.is_alphanumeric())
            .filter(|s| !s.is_empty())
            .collect();
        let has = |list: &[&str]| words.iter().any(|word| list.contains(word));
        let cell = words
            .windows(2)
            .any(|w| matches!(w, ["animal" | "plant", "cell" | "cells"]));
        // A caption can describe one arrow per writing line. Pick up the
        // whole word bank before the first scope check in that case too.
        if cell && has(&["arrow"]) && words.windows(2).any(|w| matches!(w, ["label", "lines"])) {
            return true;
        }
        let molecule =
            has(&["dna", "rna"]) && has(&["helix", "strand", "strands", "model", "nucleotides"]);
        if (cell || molecule || has(&["organelles"]))
            && has(&[
                "arrows", "callouts", "leader", "leaders", "labels", "pointers",
            ])
        {
            return true;
        }
        // A measured waveform, not an arbitrary function or a blank plotting grid.
        has(&["wave", "waves", "waveform", "waveforms"])
            && has(&["graph", "graphs", "axes", "axis", "grid", "grids"])
            && (has(&["scale", "scales"])
                || (has(&["axis", "axes"]) && text.contains(|c: char| c.is_ascii_digit())))
            && !has(&["empty", "blank", "coordinate", "function", "equation"])
    }

    // A label diagram can extend up beside a framed word bank. If the
    // proposed top edge cuts the frame, include the whole bank before
    // asking the normal scope reviewer. Never infer a word or an answer.
    fn frame_top(page: &image::GrayImage, bounds: [u32; 4]) -> Option<u32> {
        let [top, left, bottom, right] = bounds;
        let (w, h) = page.dimensions();
        if !(400..=4096).contains(&w)
            || !(400..=4096).contains(&h)
            || !(80..=400).contains(&top)
            || bottom > 1000
            || bottom < top + 400
            || right > 1000
            || right < left.saturating_add(500)
        {
            return None;
        }
        let y = top * h / 1000;
        let ink = |x, y| page.get_pixel(x, y).0[0] < 160;
        let mut edges = Vec::new();
        for x in left * w / 1000..right * w / 1000 {
            if !ink(x, y) {
                continue;
            }
            let mut a = y;
            let mut b = y;
            while a > y.saturating_sub(h / 5) && ink(x, a - 1) {
                a -= 1;
            }
            while b < y + h / 5 && ink(x, b + 1) {
                b += 1;
            }
            if y - a >= h / 25 && b - y >= h / 50 {
                edges.push((x, a, b));
            }
        }
        let &(l, a, b) = edges.first()?;
        let &(r, _, _) = edges.last()?;
        if a < h / 15
            || y - a >= h / 5
            || b - y >= h / 5
            || r - l < w / 7
            || r - l > w * 2 / 5
            || edges.iter().any(|&(x, t, u)| {
                (x - l).min(r - x) > w / 100 || a.abs_diff(t) > 2 || b.abs_diff(u) > 2
            })
            || !(a..=a + 2).any(|t| (l..=r).all(|x| ink(x, t)))
            || !(b - 2..=b).any(|u| (l..=r).all(|x| ink(x, u)))
        {
            return None;
        }
        Some((a - 3) * 1000 / h)
    }

    pub(super) fn include_bank(raw: &str, bytes: &[u8]) -> Option<String> {
        if crate::env_var("VERSHION_WORKSHEET_REFERENCES").as_deref() != Ok("1")
            || !raw.contains("multipart")
            || !bytes.starts_with(b"\x89PNG\r\n\x1a\n")
        {
            return None;
        }
        let mut doc = crate::ditto::json_object(raw)?;
        let questions = doc.pointer_mut("/bank/questions")?.as_array_mut()?;
        let [q] = questions.as_mut_slice() else {
            return None;
        };
        let parts = q["parts"].as_array()?;
        let stem = q["stem"].as_str()?;
        let labels = stem.lines().filter(|s| !s.trim().is_empty()).count();
        let alt = q["figure"]["alt"].as_str()?;
        if q["type"] != "multipart"
            || !(4..=12).contains(&parts.len())
            || !(parts.len()..=parts.len() + 1).contains(&labels)
            || parts.iter().any(|p| {
                !p["figure"].is_null() || !p["stem"].as_str().is_some_and(|s| s.contains("___"))
            })
            || drawing_task(stem)
            || !alt.to_ascii_lowercase().contains("cell")
            || !illustration(alt)
        {
            return None;
        }
        let bounds = serde_json::from_value(q["figure"]["box"].clone()).ok()?;
        let page = image::load_from_memory_with_format(bytes, image::ImageFormat::Png)
            .ok()?
            .into_luma8();
        q["figure"]["box"][0] = frame_top(&page, bounds)?.into();
        Some(doc.to_string())
    }

    fn drawing_task(text: &str) -> bool {
        let text = text.to_ascii_lowercase();
        let mut words = text
            .split(|c: char| !c.is_alphanumeric())
            .filter(|s| !s.is_empty())
            .peekable();
        while let Some(word) = words.next() {
            match word {
                "draw" | "sketch" | "plot" | "construct" | "trace" | "redraw" | "graphing" => {
                    return true;
                }
                "graph"
                    if matches!(
                        words.peek(),
                        Some(&("a" | "an" | "the" | "each" | "this" | "these" | "your"))
                    ) =>
                {
                    return true;
                }
                _ => (),
            }
        }
        false
    }

    // Only a blank board for graphing a line. The PHP grid reader still
    // measures the actual ink and holds unnumbered axes for teacher review.
    fn line_board(stem: &str, alt: &str) -> bool {
        let text = stem.to_ascii_lowercase();
        let desc = alt.to_ascii_lowercase();
        let words: Vec<_> = desc
            .split(|c: char| !c.is_alphanumeric())
            .filter(|s| !s.is_empty())
            .collect();
        // A reader may describe the absence of numbering explicitly. Only
        // exempt that phrase, never another numbered axis in the same crop.
        let numbered = words.iter().enumerate().any(|(i, word)| {
            *word == "numbered"
                && !(i > 0
                    && matches!(words[i - 1], "no" | "without")
                    && matches!(words.get(i + 1), Some(&("ticks" | "axes"))))
        });
        ["blank", "coordinate", "grid", "squares"]
            .iter()
            .all(|w| words.contains(w))
            && !numbered
            && ![
                "plotted", "shaded", "scale", "point", "points", "curve", "curves", "table",
            ]
            .iter()
            .any(|w| words.contains(w))
            && text.contains("slope")
            && text.contains("intercept")
            && text.contains('=')
            && !text.contains(['<', '>', '≤', '≥'])
            && ![
                "inequalit",
                "shade",
                "label",
                "parallel",
                "perpendicular",
                "systems",
                "quadratic",
            ]
            .iter()
            .any(|p| text.contains(p))
            && [
                "graph each line",
                "graph each equation",
                "graph the line",
                "graph the equation",
            ]
            .iter()
            .any(|p| text.contains(p))
    }

    // An earlier dropped item can shift the output index. Resolve the
    // confirmed parent by original bank index, even for repeated pictures.
    fn confirmed<'a>(
        items: &'a [SourceItem],
        question: usize,
        indices: &[usize],
        boxes: &'a Value,
    ) -> Option<(&'a SourceItem, &'a str)> {
        confirmed_picture(items, question, indices, boxes, false)
    }

    fn confirmed_picture<'a>(
        items: &'a [SourceItem],
        question: usize,
        indices: &[usize],
        boxes: &'a Value,
        missing_task: bool,
    ) -> Option<(&'a SourceItem, &'a str)> {
        let mut owners = items.iter().filter(|s| s.question_index == Some(question));
        let s = owners.next()?;
        let id = s.id.as_deref().filter(|id| !id.trim().is_empty())?;
        if owners.next().is_some()
            || !indices.contains(&s.index)
            || !match s.status.as_str() {
                "saved" | "saved_figure_only" => !missing_task,
                "saved_figure_only_unresolved" => missing_task,
                _ => false,
            }
            || s.figure != "attached"
            || s.reason.is_some()
            || !s.figure_review.is_empty()
            || !s.figure_source.as_ref().is_some_and(|f| {
                f.path == "/figure" && f.origin == "question" && f.part_index.is_none()
            })
        {
            return None;
        }
        let mut matches = boxes
            .as_array()?
            .iter()
            .filter(|row| row["index"] == s.index);
        let row = matches.next()?;
        if matches.next().is_some() || row["owner"] != "/figure" || row["id"].as_str() != Some(id) {
            return None;
        }
        Some((s, row["figure"]["alt"].as_str()?))
    }

    fn cached(crop: &[u8], q: &Question, s: &SourceItem, cfg: &AiCfg) -> bool {
        crate::env_var_os("VERSHION_WORKSHEET_CACHE").is_some_and(|root| {
            worksheet_cache::key(
                std::path::Path::new(&root),
                crop,
                &q.stem,
                s.label.as_deref(),
                None,
                cfg,
            )
            .is_file()
        })
    }

    pub(super) fn keep(
        items: &[SourceItem],
        question: usize,
        q: &Question,
        review: Option<&SourceBoxReviewTrace>,
        crop: &[u8],
        cfg: &AiCfg,
    ) -> bool {
        if crop.is_empty() || crate::env_var("VERSHION_WORKSHEET_REFERENCES").as_deref() != Ok("1")
        {
            return false;
        }
        let Some((s, alt)) = review
            .and_then(|r| confirmed(items, question, &r.confirmed_indices, &r.original_boxes))
        else {
            return false;
        };
        let board = matches!(q.kind, Kind::Short { .. }) && line_board(&q.stem, alt);
        if !board
            && (!illustration(alt)
                || drawing_task(&q.stem)
                || s.directions.as_ref().is_some_and(|d| drawing_task(&d.text))
                || matches!(&q.kind, Kind::Multipart { parts } if parts.iter().any(|part| drawing_task(&part.stem))))
        {
            return false;
        }
        // Let the existing cache path re-render and validate any candidate.
        !cached(crop, q, s, cfg)
    }

    #[cfg(test)]
    mod studio_references {
        use super::*;

        #[test]
        fn only_extend_across_a_complete_frame() {
            let bounds = [245, 30, 940, 960];
            let mut page = image::GrayImage::from_fn(800, 1000, |x, y| {
                let edge = ((x == 530 || x == 730) && (140..=294).contains(&y))
                    || ((y == 140 || y == 294) && (530..=730).contains(&x));
                image::Luma([if edge { 0 } else { 255 }])
            });
            assert_eq!(frame_top(&page, bounds), Some(137));
            assert_eq!(frame_top(&page, [115, 30, 940, 960]), None);
            assert_eq!(frame_top(&page, [245, 30, 940, 890]), None);
            assert_eq!(frame_top(&page, [u32::MAX, 30, 940, 960]), None);
            page.put_pixel(634, 140, image::Luma([255]));
            assert_eq!(frame_top(&page, bounds), None);
            page.put_pixel(634, 140, image::Luma([0]));
            for y in 146..=289 {
                page.put_pixel(620, y, image::Luma([0]));
            }
            assert_eq!(frame_top(&page, bounds), None);
        }
        use crate::ditto::FigureSource;
        use serde_json::json;

        #[test]
        fn only_detailed_science_references() {
            for alt in [
                "Animal cell with arrows",
                "Plant cell diagram with label lines, each with an arrow",
                "Plant cell with leader lines",
                "DNA double helix with labels",
                "Labelled wave curves on grids, each with a scale",
                "Graphs of two waves, vertical axis from -3 to 3",
            ] {
                assert!(illustration(alt), "{alt}");
            }
            for alt in [
                "Cell phone with arrows",
                "Diagram of plant cells",
                "Animal cell with an arrow showing water movement",
                "Laboratory setup with label lines, each with an arrow",
                "Battery with labels",
                "Coordinate plane, scale 2",
                "Right triangle with labels",
                "Blank wave grid with scale",
                "Sine wave function graph with 2 axes",
                "Wave on the ocean",
                "",
            ] {
                assert!(!illustration(alt), "{alt}");
            }
            assert!(!drawing_task(
                "Use the graphs to identify the smaller amplitude."
            ));
            assert!(drawing_task("Sketch a second wave."));
            assert!(drawing_task("Graph each wave on the grid."));
        }

        #[test]
        fn restrict_boards_to_unmarked_line_tasks() {
            let alt = "Blank coordinate grid with equal squares";
            let stem = "Graph the line using slope and y-intercept. y = 3x + 1";
            assert!(line_board(stem, alt));
            for absence in ["no numbered ticks", "without numbered axes"] {
                assert!(line_board(stem, &format!("{alt}, {absence}")));
                for mark in ["numbered x-axis", "plotted points", "scale of 2"] {
                    assert!(!line_board(stem, &format!("{alt}, {absence}, {mark}")));
                }
            }
            assert!(!line_board(stem, &format!("{alt}, numbered ticks")));
            assert!(!line_board(
                stem,
                &format!("{alt}, no labels, numbered axes")
            ));
            assert!(!line_board(
                stem,
                "Numbered blank coordinate grid with 20 squares"
            ));
            assert!(!line_board(stem, "Coordinate grid with plotted points"));
            assert!(!line_board(&format!("{stem} Shade the solution."), alt));
            assert!(!line_board(&stem.replace("=", ">="), alt));
            assert!(!line_board("Graph the inequality y >= 3x + 1", alt));
            assert!(!line_board(
                "Identify the slope and intercept of y = x",
                alt
            ));
        }

        #[test]
        fn require_the_confirmed_parent_and_original_index() {
            let item = SourceItem {
                index: 4,
                question_index: Some(1),
                id: Some("parent".into()),
                status: "saved".into(),
                figure: "attached".into(),
                figure_source: Some(FigureSource {
                    path: "/figure".into(),
                    origin: "question".into(),
                    part_index: None,
                }),
                ..Default::default()
            };
            let mut items = [item];
            let row = json!({"index":4,"id":"parent","owner":"/figure","figure":{"alt":"Plant cell with arrows"}});
            let boxes = json!([row]);
            assert!(confirmed(&items, 1, &[4], &boxes).is_some());
            assert!(confirmed(&[items[0].clone(), items[0].clone()], 1, &[4], &boxes).is_none());
            assert!(confirmed(&items, 1, &[1], &boxes).is_none());
            assert!(confirmed(&items, 4, &[4], &boxes).is_none());
            assert!(confirmed(&items, 1, &[4], &json!([row, row])).is_none());
            let mut wrong = boxes.clone();
            wrong[0]["id"] = json!("other");
            assert!(confirmed(&items, 1, &[4], &wrong).is_none());
            items[0].status = "saved_figure_box_unresolved".into();
            assert!(confirmed(&items, 1, &[4], &boxes).is_none());
            items[0].status = "saved".into();
            items[0].id = None;
            let mut no_id = boxes.clone();
            no_id[0]["id"] = Value::Null;
            assert!(confirmed(&items, 1, &[4], &no_id).is_none());
            items[0].id = Some("parent".into());
            items[0].figure_source.as_mut().unwrap().part_index = Some(0);
            assert!(confirmed(&items, 1, &[4], &boxes).is_none());
            items[0].figure_source.as_mut().unwrap().part_index = None;
            items[0].figure_source.as_mut().unwrap().path = "/parts/0/figure".into();
            assert!(confirmed(&items, 1, &[4], &boxes).is_none());
        }
    }
}
