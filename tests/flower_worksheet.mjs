// Private, synthetic fixture for flower_worksheet.php. The two drawings
// deliberately differ. No uploaded image, source key or stored receipt.
import assert from 'node:assert/strict';
import {flowerParts,flowerLabels,flowerSpec,readFlowerDrawing} from '../javascript/stemstudio-flower-drawing.js';

const order=['stigma','petal','filament','ovule','sepal','anther','style','pistil','stamen','ovary','receptacle','stem'];
const examples=[10,12].map(count=>{
    const keys=order.slice(0,count);
    const labels=Object.fromEntries(keys.map((key,i)=>[key,i+1]));
    function draw(settings) {
        const spec=flowerSpec({settings,labels});
        assert.deepEqual(readFlowerDrawing(spec.params),{settings,labels});
        return spec;
    }
    const settings=count===10 ? {span:274,height:367,width:140} : {span:302,height:332,width:118};
    const centers=flowerLabels({settings,labels});
    return {answers:keys.map(k=>flowerParts[k]),centers:keys.map(k=>centers[k]),
        crop:draw({span:248,height:400,width:158}),drawing:draw(settings)};
});

process.stdout.write(JSON.stringify(examples));
