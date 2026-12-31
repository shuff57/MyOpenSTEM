<?php
function stemStudioGridNotice(): string {
    return _('The source table may be clipped or include another task. Compare every heading, given value and blank with the original before approving.');
}

function stemStudioGridAlert(array $draft,int $page): string {
    return '• '.mb_substr(preg_replace('/\s+/u',' ',trim($draft['sourceLabel']??$draft['title']??'')),0,254).
        ' · '.stemStudioReviewPages([$page]).' · '.stemStudioGridNotice();
}

// Keep the selected document's page numbers, including nonconsecutive gaps.
function stemStudioReviewPages(array $pages): string {
    $pages=array_values(array_unique($pages));
    sort($pages,SORT_NUMERIC);
    if (count($pages)===1) return sprintf(_('Page %d'),$pages[0]);
    $ranges=[];
    for ($i=0;$i<count($pages);$i++) {
        $first=$pages[$i];
        while (isset($pages[$i+1]) && $pages[$i+1]===$pages[$i]+1) $i++;
        $ranges[]=$pages[$i]===$first ? (string)$first : $first.'–'.$pages[$i];
    }
    return sprintf(_('Pages %s'),implode(', ',$ranges));
}

// A draft can combine several worksheets. The bullet keeps a scoped warning
// together across append and autosave without adding fields to a signed item.
function stemStudioPageNotice(string $title,array $empty,array $skipped,array $illustrated): string {
    $messages=[];
    if ($empty) $messages[]=stemStudioReviewPages($empty).' · '._('No questions were read. Check the original.');
    if ($skipped) $messages[]=stemStudioReviewPages($skipped).' · '._('Some exercises were skipped.');
    if ($illustrated) $messages[]=stemStudioReviewPages($illustrated).' · '._('Rebuild the illustrated options before assigning.');
    if (!$messages) return '';
    $source=mb_substr(preg_replace('/\s+/u',' ',trim($title)),0,254);
    return '• '.($source!==''?$source:_('Worksheet')).' · '.implode(' ',$messages);
}

// Add one note without ever passing the saved limit. A short field keeps its
// order. An over-long one keeps the page alerts and then this note, and says
// that it was shortened.
function stemStudioAddReviewNote(string $notes,string $note): string {
    $all=trim($notes."\n".$note);
    return mb_strlen($all)<=2000 ? $all : stemStudioReviewNotes($note."\n".$notes);
}

// Keep the coverage line and any shortening notice ahead of detailed notes.
// The markers are also used by stemstudio-review-notes.js when appending.
function stemStudioReviewNotes(string $notes,string $manualKeys=''): string {
    $alerts=[];
    $details=[];
    $shortened=false;
    if (trim($manualKeys)!=='') $details[]=trim($manualKeys);
    foreach (preg_split('/\R/u',$notes) as $line) {
        $line=trim($line);
        if ($line==='') continue;
        if (str_starts_with($line,'• ')) $alerts[]=$line;
        elseif (str_starts_with($line,'… ')) $shortened=true;
        else $details[]=$line;
    }
    $all=implode("\n",array_merge($alerts,$details));
    if (!$shortened && mb_strlen($all)<=2000) return $all;
    $notice='… '._('Some import notes were shortened. Check all selected pages against the original.');
    $prefix=implode("\n",array_merge($alerts,[$notice]));
    $body=implode("\n",$details);
    $limit=2000-mb_strlen($prefix)-1;
    if ($limit<=1) return mb_substr(implode("\n",$alerts),0,1998-mb_strlen($notice))."…\n".$notice;
    if (mb_strlen($body)>$limit) {
        // Prefer whole notes unless even the first detail is too long.
        $body=mb_substr($body,0,$limit-1);
        $last=mb_strrpos($body,"\n");
        $body=$last===false ? rtrim($body).'…' : mb_substr($body,0,$last);
    }
    return rtrim($prefix."\n".$body);
}
