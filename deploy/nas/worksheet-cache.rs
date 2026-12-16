// Included in the pinned verSHion ai module. Cache only editable, accepted
// redraws. The source image and question text are hashed, never persisted.
#[cfg(not(target_arch = "wasm32"))]
mod worksheet_cache {
    use super::*;
    use sha2::{Digest, Sha256};
    use std::{fs, path::{Path, PathBuf}};

    // A shared coil label cannot stand in for two separately measured lengths.
    // Require visible captions before accepting or reusing this comparison.
    pub(super) fn loses_labels(spec: &crate::model::FigureSpec) -> bool {
        if spec.id != "spring" || spec.params.get("picture").and_then(Value::as_str) != Some("Before and after") {
            return false;
        }
        ["unloaded_length", "loaded_length", "no_load_label", "object_label"].iter().any(|&key| {
            let text = spec.params.get(key).and_then(Value::as_str).unwrap_or("").trim();
            text.is_empty() || text == "-" || text.eq_ignore_ascii_case("none")
                || (key.ends_with("_length") && !text.chars().any(|c| c.is_ascii_digit()))
        })
    }

    pub(super) fn key(root: &Path, crop: &[u8], stem: &str, label: Option<&str>,
                      choice: Option<ChoiceRef>, cfg: &AiCfg) -> PathBuf {
        let settings = json!([1, stem, label, choice, cfg.provider, cfg.base, cfg.model,
            cfg.native_tools, cfg.catalog_only, cfg.think, figure_request_for_item(stem,"",label)]);
        let hash = Sha256::new().chain_update(Sha256::digest(crop))
            .chain_update(settings.to_string()).finalize();
        root.join(format!("{hash:x}.json"))
    }

    fn signature(path: &Path, spec: &crate::model::FigureSpec, png: &[u8]) -> String {
        let hash = Sha256::new().chain_update(path.to_string_lossy().as_bytes())
            .chain_update(json!(spec).to_string()).chain_update(Sha256::digest(png)).finalize();
        format!("{hash:x}")
    }

    pub(super) fn save(path: &Path, spec: &crate::model::FigureSpec, png: &[u8]) {
        use std::io::Write;
        let entry = json!({"figure":spec,"digest":signature(path,spec,png)}).to_string();
        if entry.len() > 131072 { return; }
        let tmp = path.with_extension(format!("{}-{:?}.tmp",std::process::id(),std::thread::current().id()));
        if let Ok(mut f) = fs::OpenOptions::new().create_new(true).write(true).open(&tmp) {
            if f.write_all(entry.as_bytes()).is_ok() && fs::rename(&tmp,path).is_ok() { return; }
            let _ = fs::remove_file(tmp);
        }
    }

    pub(super) fn load(path: &Path, question_index: usize, choice: Option<ChoiceRef>) -> Option<RedrawOutcome> {
        let meta = fs::symlink_metadata(path).ok()?;
        if !meta.is_file() || meta.len()>131072 || meta.modified().ok()?.elapsed().ok()?.as_secs()>30*86400 {
            return None;
        }
        let entry: Value = serde_json::from_slice(&fs::read(path).ok()?).ok()?;
        let spec: crate::model::FigureSpec = serde_json::from_value(entry["figure"].clone()).ok()?;
        if loses_labels(&spec) { return None; }
        let (actual,png) = crate::figure_agent::render_png(&spec.id,&json!(spec.params)).ok()?;
        if actual!=spec || entry["digest"]!=signature(path,&spec,&png) { return None; }
        let img = crate::store::put_image(&png).ok()?;
        Some((Some((img,spec.clone())),FigureImportTrace {
            executions:vec![], question_index, choice, sees:None, steps:vec![], spec:Some(spec),
            review:Some(crate::figure_agent::Verdict{matches:true,problems:vec![]}), accepted:true,
            note:"Reused a previously reviewed identical redraw, verified by rendering again.".into(),
            error:None, failure:None
        }))
    }
}

#[cfg(test)]
mod studio_measurements {
    use super::*;
    #[test]
    fn measured_spring_requires_every_caption_and_survives_reload() {
        let input = json!({"orientation":"Hanging","picture":"Before and after",
            "unloaded_length":"8 cm","loaded_length":"12.5 cm","no_load_label":"no load",
            "object_label":"9 N","extension":56.25,"spring_label":"none","show_extension":false});
        let (spec, png) = crate::figure_agent::render_png("spring",&input).unwrap();
        assert!(!worksheet_cache::loses_labels(&spec));
        let (again, rendered) = crate::figure_agent::render_png("spring",&json!(spec.params)).unwrap();
        assert_eq!(again,spec);
        assert_eq!(png,rendered);
        let def = crate::figures::registry().into_iter().find(|f| f.id == "spring").unwrap();
        let svg = def.svg(&crate::figures::spec::params_from_spec(&def,&spec));
        for key in ["unloaded_length","loaded_length","no_load_label","object_label"] {
            let expected = format!(">{}<",input[key].as_str().unwrap());
            assert_eq!(svg.matches(&expected).count(),1);
            let mut incomplete = spec.clone();
            incomplete.params.insert(key.to_owned(),json!("none"));
            assert!(worksheet_cache::loses_labels(&incomplete));
        }
    }
}
