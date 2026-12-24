// Keep this order aligned with flower3d/parts.json and the native grader.
export const flowerParts=Object.freeze({
    petal:'Petal', sepal:'Sepal', anther:'Anther', filament:'Filament', stigma:'Stigma',
    style:'Style', ovary:'Ovary', ovule:'Ovule', receptacle:'Receptacle', stalk:'Flower stalk'
});

export function newFlowerQuestion() {
    return {type:'flower3d',title:'Interactive 3D flower',points:1,
        prompt:'Select the two parts that make up a stamen.',
        targets:['anther','filament'],partial:true};
}
