<?php
// A legacy radio card can still contain hidden select-all fields. Only a
// deliberate larger layout gets more than three distractor inputs. Use the
// same limit for the author, native renderer and independent grader.
function stemStudioChoiceSlots(array $item): int {
    if (($item['type']??null)==='multans') return 6;
    return ($item['type']??null)==='choices' && in_array($item['choiceSlots']??null,[4,5,6],true)
        ? $item['choiceSlots'] : 3;
}

function stemStudioDistractors(array $item): array {
    return array_slice(['wrong1','wrong2','wrong3','wrong4','wrong5','wrong6'],0,stemStudioChoiceSlots($item));
}
