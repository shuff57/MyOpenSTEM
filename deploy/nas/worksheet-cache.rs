// Included in the pinned verSHion ai module. Cache only editable, accepted
// redraws. The source image and question text are hashed, never persisted.
#[cfg(not(target_arch = "wasm32"))]
mod worksheet_cache {
    use super::*;
    use sha2::{Digest, Sha256};
    use std::{fs, path::{Path, PathBuf}};

    // This template shows a relative extension, not the two measured lengths
    // printed beside a before/after spring. Preserve the original crop.
    pub(super) fn loses_labels(spec: &crate::model::FigureSpec) -> bool {
        spec.id == "spring" && spec.params.get("picture").and_then(Value::as_str) == Some("Before and after")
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
