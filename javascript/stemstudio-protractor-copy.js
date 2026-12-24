import {fitsDraft} from './stemstudio-draft-size.js?v=1';
import '../assessment/libs/figureangle.js?v=3';
import {validAngle} from './stemstudio-protractor.js?v=2';
import {diagramToScale,openMeasurement} from './stemstudio-measurement-dialog.js?v=2';
export {diagramToScale};

const directions='Check that no original question gives away the answer.';
const limit='Make room in the draft before adding another question.';

export function makeAngleMeasurement({id,root,node,button,field,card,active,state,item,
        append,byId,message,imageUrl,stale}) {
    if (!active() || !diagramToScale(item)) return stale();
    if (!/^[a-z0-9-]{1,90}$/.test(id)) return message('Choose an image to measure first.',true);
    if (state.draft.questions.length>=100) return message(limit,true);
    const draft=state.draft;
    const reference={};
    if (typeof item.sourceLabel==='string' && item.sourceLabel.trim())
        reference.sourceLabel=Array.from(item.sourceLabel.trim()).slice(0,254).join('');
    if (Number.isSafeInteger(item.sourcePage) && item.sourcePage>0) reference.sourcePage=item.sourcePage;
    const reviewed=next=>({...next,...reference,worksheetImport:true,approved:false,
        sourceWarning:'Check the image scale, the named angle and the acceptable range. '+directions});
    function validate(next) {
        if (draft.questions.length>=100) return limit;
        if (draft.questions.some(q=>q.type==='figureangle' && q.targetImage?.id===id && q.prompt===next.prompt))
            return 'A measurement question with this image and prompt is already in the draft.';
        const candidate={...draft,questions:[...draft.questions,reviewed(next)]};
        if (!fitsDraft(candidate,state.draftRev))
            return 'This would exceed the draft size limit. '+limit;
    }
    function apply(measurement) {
        const next=reviewed(measurement);
        append(next);
        const added=byId('draft-questions').children[draft.questions.indexOf(next)];
        added?.querySelector('[data-review-field="prompt"]')?.focus({preventScroll:true});
        added?.scrollIntoView({block:'start'});
        message('Measurement question added for review. Try a student answer and check its credit. '+directions);
    }
    openMeasurement({root,node,button,field,id,src:imageUrl(id),validAngle,card,
        active:()=>state.draft===draft && active(),stale,validate,apply});
}
