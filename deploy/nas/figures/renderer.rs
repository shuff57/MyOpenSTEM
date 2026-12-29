// Native bin target in an archived copy of verSHion's locked figures-wasm
// workspace. No app startup, local store, AI client or document parser.
use serde_json::{Value as Json, json};
use std::io::{Read, Write};
use vershion_figures::figures::{self, AV, FigureDef, Kind, Params};

const CONTRACT: &str = env!("STUDIO_FIGURE_CONTRACT");

fn answer_value(value: &AV) -> Json {
    match value {
        AV::B(v) => json!(v),
        AV::S(v) => json!(v),
    }
}

// Export the actual conditional edits. A Punnett ratio already hidden
// should stay hidden rather than being replaced by a blank line.
fn student_edits(def: &FigureDef) -> Json {
    if figures::hides_answers(&(def.params)()) {
        return json!([[figures::SHOW_ANSWERS, [], false]]);
    }
    let mut edits = vec![];
    if let Some(rule) = figures::answer_rule(def.id) {
        for (key, from, to) in rule.student {
            edits.push(json!([
                key,
                from.iter().map(answer_value).collect::<Vec<_>>(),
                answer_value(to)
            ]));
        }
    }
    Json::Array(edits)
}

// Some labels depend on other controls (e.g. acid vs base, or a time
// unit). Empty labels in desktop cards need the standalone field's label.
fn labels(def: &FigureDef, params: &Params) -> Json {
    let mut labels = json!({});
    for field in (def.params)() {
        let label = figures::dynamic_label(def.id, field.key, params)
            .or_else(|| figures::label_for(def.id, field.key, params).map(str::to_owned));
        if let Some(label) = label.filter(|s| !s.is_empty() && s != field.label) {
            labels[field.key] = json!(label);
        }
    }
    labels
}

fn catalog() -> Json {
    let rows = figures::registry()
        .iter()
        .map(|def| {
            let mut row = figures::schema::param_schema(def);
            row["subject"] = json!(def.subject.name());
            row["student"] = student_edits(def);
            row["labels"] = labels(def, &figures::start_params(def));
            row
        })
        .collect::<Vec<_>>();
    json!({"contract": CONTRACT, "figures": rows})
}

// params_from_json deliberately ignores unknowns and normalizes values in
// interactive clients. At a file / process boundary that could turn a typo
// or a truncated label into a seemingly successful saved illustration.
fn valid(kind: &Kind, value: &Json) -> bool {
    match kind {
        Kind::Bool => value.is_boolean(),
        Kind::Int { min, max } => value.as_i64().is_some_and(|n| (*min..=*max).contains(&n)),
        Kind::Float { min, max, .. } => value.as_f64().is_some_and(|n| (*min..=*max).contains(&n)),
        Kind::Choice(options) => value.as_str().is_some_and(|s| options.contains(&s)),
        Kind::Color(_) => value.as_str().is_some_and(|s| {
            s.len() == 7 && s.starts_with('#') && s[1..].bytes().all(|b| b.is_ascii_hexdigit())
        }),
        Kind::Text => value.as_str().is_some_and(|s| s.chars().count() <= 500),
        Kind::Long | Kind::List | Kind::Data { .. } => {
            value.as_str().is_some_and(|s| s.chars().count() <= 24_000)
        }
    }
}

fn read_params(def: &FigureDef) -> Result<Params, String> {
    let mut bytes = vec![];
    std::io::stdin()
        .take(60_001)
        .read_to_end(&mut bytes)
        .map_err(|e| e.to_string())?;
    if bytes.len() > 60_000 {
        return Err("Figure settings exceed 60000 bytes".into());
    }
    let values: Json = serde_json::from_slice(&bytes).map_err(|_| "Invalid figure JSON")?;
    let defs = (def.params)();
    for (key, value) in values.as_object().ok_or("Expected a parameter object")? {
        let field = defs
            .iter()
            .find(|d| d.key == key)
            .ok_or_else(|| format!("Unknown setting {key}"))?;
        if !valid(&field.kind, value) {
            return Err(format!("Invalid setting {key}"));
        }
    }
    Ok(figures::params_from_json(def, &values))
}

// The upstream interactive plotter tolerates partially typed rows. Applying
// a diagram must account for every pair, including rows pasted after a header.
fn check_pairs(text: &str) -> Result<(), String> {
    use figures::data;
    let parsed = data::read(text, 2);
    let rows = data::parse_table(text);
    let header = rows.first().is_some_and(|cells| {
        cells.len() == 2 && cells.iter().all(|s| {
            s.chars().any(char::is_alphabetic) && s.trim_end_matches('%').parse::<f64>().is_err()
        })
    });
    if parsed.truncated
        || rows.iter().any(|cells| cells.len() != 2)
        || (header && parsed.rows.is_empty())
        || rows.len() != parsed.rows.len() + usize::from(header)
    {
        return Err("Use one pair per row, optionally preceded by column headings".into());
    }
    Ok(())
}

fn render(id: &str, mode: &str) -> Result<(), String> {
    let def = figures::registry()
        .into_iter()
        .find(|d| d.id == id)
        .ok_or("Unknown figure")?;
    let p = read_params(&def)?;
    // An editor diagnostic drawn into an SVG is not a student image.
    match id {
        "geometry-diagram" => figures::geometry_diagram::validate(&p)?,
        "coordinate-grid" => {
            if p.f("xmin") >= p.f("xmax") || p.f("ymin") >= p.f("ymax") {
                return Err("Check the order of the grid bounds".into());
            }
            figures::math::validate_grid_shapes(&p)?;
        }
        "polar-grid" => figures::polar::validate(&p)?,
        "direction-field" => figures::direction_field::validate(&p)?,
        "bar-chart" => figures::stats::studio_bar_data(p.s("data"))?,
        "scatterplot" => check_pairs(&figures::stats::scatter::point_rows(p.s("pts")))?,
        "residual-plot" => {
            check_pairs(p.s("pts"))?;
            let points = figures::data::pairs(p.s("pts"));
            if figures::stats::scatter::fit(&points).is_none()
                || !points.iter().any(|point| point.0 != points[0].0)
            {
                return Err("Residuals require at least two distinct x values".into());
            }
        }
        _ => {}
    }
    // Check the complete observation set for every output mode. Student
    // copies hide the answer without changing any point or axis setting.
    let scatter = if id == "scatterplot" {
        let (svg, report) = figures::stats::scatter::render_with_diagnostics(&p);
        if report["status"] == "not_a_plot" {
            return Err("Check the pairs and the axis ranges".into());
        }
        if report["counts"]["skipped_manual_out_of_range"] != 0 {
            return Err("Expand the axis ranges to include every point".into());
        }
        Some(svg)
    } else {
        None
    };
    let svg = match mode {
        // Independent reference for the browser's student controls in tests.
        "student" => figures::answer_pair(&def, &p).ok_or("No student copy")?.0,
        "render" | "preview" => scatter.unwrap_or_else(|| (def.render)(&p)),
        _ => return Err("Unknown mode".into()),
    };
    if figures::chart::STUDIO_PLACEHOLDER.get() {
        return Err("The figure only contains an editor diagnostic".into());
    }
    figures::science::validate_output(id, &p, &svg)?;
    let measured_pair = id == "spring"
        && p.s("picture") == "Before and after"
        && (!p.s("unloaded_length").trim().is_empty() || !p.s("loaded_length").trim().is_empty());
    let png = figures::studio_png(&svg, 1.5, measured_pair)?;
    if mode == "preview" {
        std::fs::write("labels.json", labels(&def, &p).to_string()).map_err(|e| e.to_string())?;
    }
    std::io::stdout().write_all(&png).map_err(|e| e.to_string())
}

fn main() -> Result<(), String> {
    let args: Vec<_> = std::env::args().skip(1).collect();
    match args.as_slice() {
        [mode, contract] if mode == "verify" && contract == CONTRACT => Ok(()),
        [mode] if mode == "catalog" => {
            println!("{}", catalog());
            Ok(())
        }
        [mode, id, contract] if contract == CONTRACT => render(id, mode),
        _ => Err("Expected catalog, or render/preview/student ID CONTRACT".into()),
    }
}
