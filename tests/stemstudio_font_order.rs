// Included in the patched renderer's figures module by stemstudio_runtime.sh.
mod studio_font_order {
    use super::append_system_faces;
    use crate::fonts::Face;
    use resvg::usvg::fontdb::{Database, Source};

    #[test]
    fn discovery_order_cannot_change_the_first_fallback() {
        let mut inventory = Database::new();
        inventory.load_font_data(Face::SansRegular.bytes().to_vec());
        let original = inventory.faces().next().unwrap();
        let mut files = Vec::new();
        for (path, index) in [("Serif.ttf", 0), ("Sans.ttf", 1), ("Sans.ttf", 0)] {
            let mut face = original.clone();
            face.source = Source::File(path.into());
            face.index = index;
            files.push(face);
        }
        for order in [[0, 1, 2], [2, 1, 0], [1, 0, 2]] {
            let mut system = Database::new();
            for i in order {
                system.push_face_info(files[i].clone());
            }
            let mut fonts = Database::new();
            // A bundled print face must still come before the system fonts.
            fonts.load_font_data(Face::NotoBold.bytes().to_vec());
            let first = fonts.faces().next().unwrap().id;
            append_system_faces(&mut fonts, &system);
            assert_eq!(fonts.faces().next().unwrap().id, first);
            let paths: Vec<_> = fonts
                .faces()
                .skip(1)
                .map(|f| {
                    let Source::File(path) = &f.source else {
                        panic!("expected a file")
                    };
                    assert_eq!(fonts.face(f.id).unwrap().index, f.index);
                    (path.to_str().unwrap(), f.index)
                })
                .collect();
            assert_eq!(paths, [("Sans.ttf", 0), ("Sans.ttf", 1), ("Serif.ttf", 0)]);
        }
    }
}
