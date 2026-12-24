<?php
// Stands in for the private model router in tests/stemstudio_review_api.sh.
// It answers from a script. It is never deployed and calls nothing.
$body=json_decode((string)file_get_contents('php://input'),true);
$system=(string)($body['messages'][0]['content']??'');
$parts=$body['messages'][1]['content']??[];
$parts=is_array($parts) ? $parts : [];
$content=json_decode((string)(end($parts)['text']??''),true)??[];
$images=count(array_filter($parts,static fn($part)=>($part['type']??'')==='image_url'));
if (str_starts_with($system,'Proofread') && $images) {
    $results=[];
    foreach ($content['exercises']??[] as $exercise) {
        // tests/parity_seeded.py --fake wants some differences to count.
        $differs=getenv('FAKE_DIFFERS')==='odd' && $exercise['index']%2;
        $results[]=['index'=>$exercise['index'],'found'=>true,'match'=>!$differs,
            'differences'=>$differs ? [['field'=>'prompt','page'=>'scripted','question'=>'scripted']] : [],
            'evidence'=>'The wording and both numbers match the printed exercise.'];
    }
    $reply=['results'=>$results];
} elseif (isset($content['teacher_note']) && $images) {
    $reply=['found'=>true,'summary'=>'Corrected the sum.','question'=>['prompt'=>'Calculate. 8 + 5','number'=>'13']];
} else {
    http_response_code(400);
    exit;
}
header('Content-Type: application/json');
echo json_encode(['id'=>'test','model'=>$body['model']??'','usage'=>['prompt_tokens'=>100,'completion_tokens'=>50,'total_tokens'=>150,'cost'=>0.002],
    'choices'=>[['finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode($reply)]]]]);
