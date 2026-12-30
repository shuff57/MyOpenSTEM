<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudiomodels.php';
expectWorksheet(StemStudioWorksheetModels::$importBudget===null,'Non-worksheet model entry started an import');
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiocost.php';

function stemStudioLoad(...$args) {return ['document'=>[]];}
function expectWorksheet($ok,$msg) {if (!$ok) throw new RuntimeException($msg);}
$CFG['GEN']=['stem_ai_model'=>'original','stem_ai_url'=>'http://unused.invalid'];
$file=tempnam(sys_get_temp_dir(),'test-worksheet');
try {
    expectWorksheet(!StemStudioWorksheetModels::enabled(),'Default override');
    $CFG['GEN']['stem_worksheet_cheaper_key_file']=$file;
    file_put_contents($file,"line\nbreak");
    expectWorksheet(!StemStudioWorksheetModels::ready(),'Key injection');
    file_put_contents($file,"fake-key\n");
    expectWorksheet(StemStudioWorksheetModels::ready(),'Key unavailable');
    $CFG['GEN']['stem_worksheet_vision']='qwen3.5-flash';
    $models=StemStudioWorksheetModels::models();
    expectWorksheet(!StemStudioWorksheetModels::independent($models),'Activated outside upload');
    expectWorksheet(stemStudioModelSettings()['document']['hint']['model']==='original','Student hints changed');
    try {
        stemStudioConvertDocument(['bytes'=>'invalid','type'=>'image'],'Bad');
        throw new RuntimeException('Invalid image accepted');
    } catch (InvalidArgumentException $e) {}
    expectWorksheet(!StemStudioWorksheetModels::$active && StemStudioWorksheetModels::$importBudget===null &&
        stemStudioModelSettings()['document']['hint']['model']==='original','Leaked worksheet routing or budget on failure');
    StemStudioWorksheetModels::$active=true;
    expectWorksheet(StemStudioWorksheetModels::independent($models),'Missing verification pair');
    expectWorksheet(!StemStudioWorksheetModels::canReview(),'Unexpected premium access');
    $CFG['GEN']['stem_worksheet_sonnet']=true;
    StemStudioWorksheetModels::$reviewsLeft=2;
    expectWorksheet(stemStudioModelReady('review') && stemStudioModelSettings()['document']['review']['model']==='claude-sonnet-5.5','Review routing');
    StemStudioWorksheetModels::takeReview();
    StemStudioWorksheetModels::takeReview();
    expectWorksheet(!stemStudioModelReady('review'),'Call limit ignored');
    unset($CFG['GEN']['stem_worksheet_sonnet']);
    $CFG['GEN']['stem_worksheet_vision']='qwen3.8-omni-flash';
    $omni=stemStudioModelSettings()['document'];
    expectWorksheet($omni['hint']['model']==='qwen3.8-omni-flash' && $omni['draft']===$models['draft'] &&
        StemStudioWorksheetModels::independent($omni) && !StemStudioWorksheetModels::independent($models),'Omni routing');
    $CFG['GEN']['stem_worksheet_vision']='unlisted';
    try {
        StemStudioWorksheetModels::vision();
        throw new LogicException('Unknown model allowed');
    } catch (RuntimeException $expected) {}
    unset($CFG['GEN']['stem_worksheet_vision']);
    $terra=stemStudioModelSettings()['document'];
    expectWorksheet($terra['hint']['model']==='gpt-6.1-terra' && $terra['draft']===$omni['draft'] &&
        StemStudioWorksheetModels::independent($terra),'Terra default routing');
    expectWorksheet($terra[StemStudioWorksheetModels::writer()]['model']===StemStudioWorksheetModels::VISION &&
        $terra[StemStudioWorksheetModels::blindSolver()]['model']===StemStudioWorksheetModels::DRAFT,'Worksheet writer and verifier');
    $CFG['GEN']['stem_worksheet_terra_primary']=false;
    expectWorksheet(StemStudioWorksheetModels::writer()==='draft' && StemStudioWorksheetModels::blindSolver()==='hint','Legacy route');
    unset($CFG['GEN']['stem_worksheet_terra_primary']);
    $vision=StemStudioWorksheetModels::payload($terra['hint']['model'],'inspect','question',[],null);
    expectWorksheet($vision['reasoning_effort']==='high' && $vision['zdr']===false,'Terra effort or ZDR');
    $ordinary=StemStudioWorksheetModels::payload(StemStudioWorksheetModels::DRAFT,'inspect','question',[],null);
    $paired=StemStudioWorksheetModels::payload(StemStudioWorksheetModels::DRAFT,'inspect','question',[],null,true);
    expectWorksheet($ordinary['max_tokens']===8192 && !isset($ordinary['reasoning']) &&
        $paired['max_tokens']===16384 && $paired['reasoning']===['effort'=>'low'] &&
        $paired['messages']===$ordinary['messages'],'Paired label request allocation');
    expectWorksheet($vision===StemStudioWorksheetModels::payload($terra['hint']['model'],'inspect','question',[],null,true),
        'Paired labels changed another model');
    foreach ([$omni['hint'],$terra['draft']] as $other) {
        expectWorksheet(!isset(StemStudioWorksheetModels::payload($other['model'],'inspect','question',[],null)['reasoning_effort']),'Leaked effort');
    }
    $models['hint']=$models['draft'];
    expectWorksheet(!StemStudioWorksheetModels::independent($models),'Same model approved');
    $body=StemStudioWorksheetModels::payload('qwen3.5-flash','instructions','question',
        [['type'=>'image','source'=>['data'=>'abc','media_type'=>'image/png']]],['type'=>'object']);
    expectWorksheet($body['zdr']===false && $body['messages'][1]['content'][0]['image_url']['url']==='data:image/png;base64,abc','Image format');
    $usage=['prompt_tokens'=>1000,'completion_tokens'=>100,'prompt_tokens_details'=>['cached_tokens'=>200]];
    expectWorksheet(stemStudioPriceCall('qwen3.5-flash',$usage+['cost'=>0.002252])['nano']===2252000,'Vision price');
    expectWorksheet(stemStudioPriceCall('deepseek-v4.1-flash-1214',$usage+['cost'=>0])['nano']===0,'Draft price');
    expectWorksheet(stemStudioPriceCall('qwen3.8-omni-flash',$usage+['cost'=>0.000043])['nano']===43000,'Omni charge');
    expectWorksheet(stemStudioPriceCall('gpt-6.1-terra',$usage+['cost'=>0.001415])['nano']===1415000,'Terra charge');
    foreach ([null,-1,'0',true,INF] as $bad) {
        try {
            stemStudioPriceCall('qwen3.5-flash',$usage+['cost'=>$bad]);
            throw new RuntimeException('Invalid settled charge accepted');
        } catch (UnexpectedValueException $expected) {}
    }
} finally {
    StemStudioWorksheetModels::$active=false;
    unlink($file);
}
echo "Worksheet routing, isolation, attachment and pricing checks passed\n";
