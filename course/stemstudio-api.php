<?php

$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once '../init.php';
require_once '../includes/stemstudio.php';
require_once '../includes/stemstudioconversion.php';
require_once '../includes/stemstudioimportstatus.php';
require_once '../includes/stemstudiolibrary.php';
require_once '../includes/stemstudiosource.php';
require_once '../includes/stemstudiopdf.php';
require_once '../includes/stemstudiobookdrafts.php';
require_once '../includes/stemstudioworksheet.php';
require_once '../includes/stemgradequeue.php';

// Allow for Word conversion, 900 seconds of document processing and up to
// twelve 70-second key batches, plus 420s for answers and 210s for sources,
// each with at most one additional 70-second in-flight request.
const STEM_STUDIO_IMPORT_EXPIRY = 2690;

$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
if (!isset($teacherid) || $aid < 1 || $cid < 1 || !empty($_SESSION['stuview'])) {
    stemStudioJson(['error' => _('Teacher access is required.')], 403);
    exit;
}
$find = $DBH->prepare('SELECT name, submitby, displaymethod, timelimit, password FROM imas_assessments WHERE id=? AND courseid=? AND ver>=2');
$find->execute([$aid, $cid]);
$assessment = $find->fetch(PDO::FETCH_ASSOC);
if (!$assessment) {
    stemStudioJson(['error' => _('Assessment not found.')], 404);
    exit;
}
$token = $_SERVER['HTTP_X_STEM_STUDIO'] ?? '';
if (empty($_SESSION['stem_studio_token']) || !hash_equals($_SESSION['stem_studio_token'], $token)) {
    stemStudioJson(['error' => _('Reload the assessment studio and try again.')], 403);
    exit;
}
$action = $_GET['action'] ?? '';
$canGradeAxes = $assessment['submitby'] === 'by_question' && $assessment['displaymethod'] !== 'drill';
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $usageDir = $CFG['GEN']['stem_import_usage_dir']??null;
    if ($_SERVER['REQUEST_METHOD']==='GET' && $action==='importCost') {
        session_write_close();
        $last = stemStudioLoad($DBH,$aid,$userid,'lastImport')['document'];
        stemStudioJson(['usage'=>stemStudioImportStatus($last,$usageDir),'progress'=>stemStudioImportProgress($last)]);
        exit;
    }
    $settings = stemStudioSettings($DBH, $aid);
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'load') {
        stemStudioJson(['usage'=>stemStudioImportStatus(stemStudioLoad($DBH,$aid,$userid,'lastImport')['document'],$usageDir),
            'draft' => stemStudioLoad($DBH, $aid, $userid, 'draft'),
            'worksheet' => stemStudioLoad($DBH, $aid, $userid, 'worksheet'), 'settings' => $settings,
            'courseBooks' => stemStudioCourseBooks($DBH, $cid), 'coursePdfs' => stemStudioCoursePdfs($DBH, $cid)]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'lastImport') {
        $last = stemStudioLoad($DBH,$aid,$userid,'lastImport')['document'];
        if (($last['state'] ?? '') === 'running' && $last['started'] <= time()-STEM_STUDIO_IMPORT_EXPIRY) {
            $last['state'] = ($last['stage']??'')==='redraw' ? 'ready' : 'failed';
        }
        $usage = stemStudioImportStatus($last,$usageDir);
        if (($last['state']??'')==='running') unset($last['draft']);
        elseif (!empty($last['draft']['questions'])) $last['draft']=stemStudioRecoverWorksheetFields($last['draft']);
        unset($last['usageFile'],$last['fingerprint'],$last['previousNano'],$last['previousPartial']);
        stemStudioJson(['conversion'=>$last,'usage'=>$usage,'progress'=>stemStudioImportProgress($last)]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'gradeQueueStatus') {
        stemStudioJson(['queue' => stemGradeQueueStatus($DBH, $aid, $userid, $settings['revision']), 'revision' => $settings['revision']]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'rubricQuestions') {
        $info = new AssessInfo($DBH, $aid, $cid, 'all', true);
        stemStudioJson(['questions' => array_values(stemStudioRubricQuestions($DBH, $info))]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        stemStudioJson(['error' => _('Unsupported request.')], 405);
        exit;
    }
    if ($action === 'uploadCoursePdf') {
        if (!is_array($_FILES['bookPdf'] ?? null)) {
            throw new InvalidArgumentException(_('Choose a PDF of up to 20 MB.'));
        }
        $title = stemStudioText($_POST['pdfTitle'] ?? '', 160, true);
        stemStudioSaveCoursePdf($DBH, $cid, $title, $_FILES['bookPdf']);
        stemStudioJson(['coursePdfs' => stemStudioCoursePdfs($DBH, $cid)]);
        exit;
    }
    if ($action === 'cropPreview') {
        $file = $_FILES['file'] ?? [];
        $page = filter_var($_POST['page'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$page || ($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) ||
            !is_uploaded_file($file['tmp_name']) || $file['size'] > STEM_STUDIO_PDF_MAX_BYTES) {
            throw new InvalidArgumentException(_('Choose a worksheet PDF up to 20 MB and a valid page.'));
        }
        stemStudioUseModelBudget('render',120);
        header('Cache-Control: private, no-store');
        stemStudioJson(stemStudioCropPreview($file['tmp_name'], $page));
        exit;
    }
    if ($action === 'saveIllustration') {
        $file = $_FILES['file'] ?? [];
        if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size']>4000000) {
            throw new InvalidArgumentException(_('Choose a figure up to 4 MB.'));
        }
        stemStudioUseModelBudget('render',120);
        $bytes = file_get_contents($file['tmp_name']);
        // Any uploaded picture can later become a graded location. Check
        // known catalog PNGs before GD replaces their content hashes.
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            stemStudioCheckActivityPicture('studio-' . hash('sha256', $bytes), strlen($bytes));
        }
        stemStudioJson(['id'=>stemStudioSaveImage($bytes)]);
        exit;
    }
    if ($action === 'convertWorksheet' && isset($_FILES['file'])) {
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 20*1024*1024) {
            throw new InvalidArgumentException(_('Upload a worksheet up to 20 MB.'));
        }
        $title = stemStudioText($file['name'],254,true);
        $previous = stemStudioLoad($DBH,$aid,$userid,'lastImport');
        if (($previous['document']['state'] ?? '') === 'running' && $previous['document']['started'] > time()-STEM_STUDIO_IMPORT_EXPIRY) {
            throw new StemStudioConflict(_('An import is already running. Check the latest import instead.'));
        }
        $word = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION))==='docx';
        $fingerprint = stemStudioImportFingerprint($file['tmp_name'],$word,$_POST,StemStudioWorksheetModels::models());
        $prior = stemStudioImportStatus($previous['document'],$usageDir);
        $plan = ($_POST['reuse']??'')==='1' ? stemStudioImportRetryPlan($previous['document'],$fingerprint) : null;
        if ($plan===[]) {
            $draft = stemStudioRecoverWorksheetFields($previous['document']['draft']);
            $draft['title'] = $draft['sourceLabel'] = $title;
            stemStudioJson(['draft'=>$draft,'reused'=>true,'usage'=>$prior,
                'previewPdf'=>$word ? base64_encode(stemStudioWordPdf($file['tmp_name'])) : null]);
            exit;
        }
        stemStudioRequireWorksheetRuntimes();
        if (!StemStudioWorksheetModels::ready()) throw new InvalidArgumentException(_('Configure a drafting model first.'));
        stemStudioUseModelBudget('worksheet',12);
        $job = ['title'=>$title,'started'=>time(),'state'=>'running','fingerprint'=>$fingerprint,
            'usageFile'=>$usageDir ? StemStudioUsage::filename() : null,
            'previousNano'=>$prior['total']??0,'previousPartial'=>$prior['partial']??false];
        $revision = stemStudioSave($DBH,$aid,$userid,'lastImport',$previous['revision'],$job)['revision'];
        // Keep the result available after a proxy timeout, without persisting the original file.
        ignore_user_abort(true);
        session_write_close();
        try {
            $data = $word ? stemStudioWordPdf($file['tmp_name']) : file_get_contents($file['tmp_name']);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($data);
            if (!in_array($mime,['application/pdf','image/png','image/jpeg','image/webp'],true)) {
                throw new InvalidArgumentException(_('Choose a DOCX, PDF, PNG, JPEG or WebP worksheet.'));
            }
            $checkpoint=static function (string $stage,array $partial) use (&$job,&$revision,$DBH,$aid,$userid) {
                $next=stemStudioCheckpoint($job,$stage,$partial);
                if (strlen(json_encode($next,JSON_INVALID_UTF8_SUBSTITUTE))>2500000) return;
                $revision=stemStudioSave($DBH,$aid,$userid,'lastImport',$revision,$next)['revision'];
                $job=$next;
            };
            $draft = stemStudioConvertDocument(['checkpoint'=>$checkpoint,'type'=>$mime==='application/pdf'?'document':'image','bytes'=>$data,
                'retryDraft'=>$plan ? $previous['document']['draft'] : null,'retryIndices'=>$plan,
                'reuseFigures'=>($_POST['reuse']??'')==='1','fullConversion'=>($_POST['reuse']??'')!=='1',
                'firstPage'=>$_POST['firstPage']??'', 'lastPage'=>$_POST['lastPage']??''],$title,$job['usageFile']);
            $complete=['state'=>'ready','draft'=>$draft]+$job;
            unset($complete['stage'],$complete['keys']);
            stemStudioSave($DBH,$aid,$userid,'lastImport',$revision,$complete);
            $job=$complete;
        } catch (Throwable $error) {
            $job['state'] = 'failed';
            stemStudioSave($DBH,$aid,$userid,'lastImport',$revision,$job);
            throw $error;
        }
        stemStudioJson(['draft'=>$draft,'usage'=>stemStudioImportStatus($job,$usageDir),'previewPdf'=>$word ? base64_encode($data) : null]);
        exit;
    }
    $raw = file_get_contents('php://input', false, null, 0, 2500001);
    $body = is_string($raw) && strlen($raw) <= 2500000 ? json_decode($raw, true, 48) : null;
    if (!is_array($body)) {
        throw new InvalidArgumentException(_('Invalid request body.'));
    }
    $revision = filter_var($body['revision'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($revision === false) {
        throw new InvalidArgumentException(_('Invalid revision.'));
    }
    switch ($action) {
        case 'autosave':
            $draft = $body['draft'] ?? null;
            if (($draft['questions'] ?? null) === []) {
                $draft = ['title'=>stemStudioText($draft['title'] ?? '',254), 'questions'=>[]];
            } else {
                $draft = stemStudioNormalizeDraft($draft);
            }
            $result = stemStudioSave($DBH,$aid,$userid,'draft',$revision,$draft);
            break;
        case 'previewItem':
            $item = $body['item'] ?? null;
            if (!is_array($item)) throw new InvalidArgumentException(_('Choose a question.'));
            // A preview may show an unapproved draft. Never persist this override.
            $item['approved'] = true;
            $result = ['check'=>stemStudioCheckDraft($DBH,['questions'=>[$item]],$canGradeAxes)[0]];
            break;
        case 'saveCourseBook':
        case 'removeCourseBook':
            if (!isset($body['bookUrl'])) {
                throw new StemStudioConflict(_('Reload Assessment studio to manage class books.'));
            }
            $url = stemStudioText($body['bookUrl'], 512, true);
            $result = ['courseBooks' => stemStudioUpdateCourseBook($DBH, $cid, $url, $action === 'removeCourseBook')];
            break;
        case 'removeCoursePdf':
        case 'detectCoursePdfChapters':
            $id = $body['pdfId'] ?? null;
            if (!is_int($id) || $id < 1) {
                throw new InvalidArgumentException(_('Choose a saved PDF.'));
            }
            if ($action === 'detectCoursePdfChapters') {
                $result = ['chapters' => stemStudioIndexCoursePdf($DBH, $cid, $id)];
            } else {
                stemStudioRemoveCoursePdf($DBH, $cid, $id);
                $result = ['coursePdfs' => stemStudioCoursePdfs($DBH, $cid)];
            }
            break;
        case 'compose':
            $source = [];
            if (isset($body['bookReference'])) {
                $reference = $body['bookReference'];
                if (!stemStudioModelReady('draft')) {
                    throw new InvalidArgumentException(_('The site administrator has not configured a drafting model.'));
                }
                stemStudioUseModelBudget('book-source', 12);
                if (isset($reference['pdfId'])) {
                    $id = $reference['pdfId'];
                    if (!is_int($id) || $id < 1) {
                        throw new InvalidArgumentException(_('Choose a saved PDF.'));
                    }
                    if (isset($reference['pdfChapter'])) {
                        $chapterStart = $reference['pdfChapter'];
                        if (!is_int($chapterStart) || $chapterStart < 1) {
                            throw new InvalidArgumentException(_('Choose a detected chapter from this PDF.'));
                        }
                        $source = stemStudioCoursePdfChapterReference($DBH, $cid, $id, $chapterStart);
                    } else {
                        $first = $reference['firstPage'] ?? null;
                        $last = $reference['lastPage'] ?? null;
                        if (!is_int($first) || !is_int($last)) {
                            throw new InvalidArgumentException(_('Enter the first and last PDF page numbers.'));
                        }
                        $source = stemStudioCoursePdfReference($DBH, $cid, $id, $first, $last);
                    }
                } else {
                    $url = stemStudioText($reference['url'] ?? '', 512, true);
                    $books = array_column(stemStudioCourseBooks($DBH, $cid), null, 'url');
                    if (!isset($books[$url])) {
                        throw new StemStudioConflict(_('This book is no longer saved for the class. Reload Assessment studio and select a book.'));
                    }
                    $chapter = stemStudioText($reference['chapter'] ?? '', 10, true);
                    $section = isset($reference['section']) ? stemStudioText($reference['section'], 20, true) : null;
                    $source = stemStudioBookshelfChapter($books[$url]['url'], $chapter, $section);
                    $source['mode'] = 'book-reference';
                }
            }
            $result = stemStudioComposeDraft($DBH, $body, $canGradeAxes, $source);
            break;
        case 'loadCourseBookDrafts':
        case 'startCourseBookDrafts':
        case 'draftNextBookChapter':
        case 'reviewBookChapter':
        case 'saveCourseBookDraftsToLibrary':
            $book = stemStudioText($body['book'] ?? '', 512, true);
            if ($action === 'startCourseBookDrafts') {
                $count = $body['count'] ?? null;
                if (!is_int($count) || $count < 1 || $count > 10) {
                    throw new InvalidArgumentException(_('Choose between one and ten questions per chapter.'));
                }
                $document = stemStudioBookDraftsStart($DBH, $cid, $userid, $book, $count);
            } elseif ($action === 'draftNextBookChapter') {
                $retry = isset($body['retry']) ? stemStudioText($body['retry'], 16, true) : null;
                $document = stemStudioBookDraftsGenerate($DBH, $cid, $userid, $book, $retry);
            } else {
                $document = stemStudioBookDraftsLoad($DBH, $cid, $userid, $book);
            }
            $result = match ($action) {
                'reviewBookChapter' => stemStudioBookDraftsReview($DBH, $document, stemStudioText($body['chapter'] ?? '', 16, true)),
                'saveCourseBookDraftsToLibrary' => stemStudioBookDraftsSaveLibrary($DBH, $userid, $document),
                default => ['bank' => stemStudioBookDraftsSummary($document)],
            };
            break;
        case 'redrawCrop':
            stemStudioRequireWorksheetRuntimes();
            if (!$usageDir || !StemStudioWorksheetModels::enabled() || !StemStudioWorksheetModels::ready()) {
                throw new InvalidArgumentException(_('Configure worksheet inference and cost tracking first.'));
            }
            $last=stemStudioLoad($DBH,$aid,$userid,'lastImport');
            $job=$last['document']??[];
            [$question,$path]=stemStudioOriginalCrop($job,stemStudioText($body['id']??'',90,true));
            stemStudioUseModelBudget('redraw',12);
            $prior=stemStudioImportStatus($job,$usageDir);
            $job['previousNano']=$prior['total'];
            $job['previousPartial']=$prior['partial'];
            $job['started']=time();
            $job['usageFile']=StemStudioUsage::filename();
            $running=['state'=>'running','stage'=>'redraw']+$job;
            $rev=stemStudioSave($DBH,$aid,$userid,'lastImport',$last['revision'],$running)['revision'];
            ignore_user_abort(true);
            session_write_close();
            $diagram=null;
            try {
                StemStudioWorksheetModels::$active=true;
                $meter=StemStudioUsage::$active=new StemStudioUsage($usageDir,'cheaper',$job['usageFile']);
                $meter->stage='source';
                $meter->write(['route'=>'redraw']);
                $diagram=stemStudioRedrawCrop($question,$path);
            } finally {
                StemStudioUsage::$active=null;
                StemStudioWorksheetModels::$active=false;
                stemStudioSave($DBH,$aid,$userid,'lastImport',$rev,$job);
                if (isset($meter)) $meter->write(['finished'=>time(),'questions'=>0,'success'=>$diagram!==null]);
            }
            $result=['diagram'=>$diagram,'usage'=>stemStudioImportStatus($job,$usageDir)];
            break;
        case 'renderFigure':
            stemStudioRequireFigureContract($body);
            $preview = ($body['preview'] ?? false) === true;
            // Leave some of the shared rendering budget for applying edits.
            if ($preview) stemStudioUseModelBudget('render-preview', 90);
            stemStudioUseModelBudget('render', 120);
            $result = $preview ? stemStudioFigurePreview($body) : ['id'=>stemStudioRenderFigure($body)];
            break;
        case 'convertWorksheet':
            stemStudioRequireWorksheetRuntimes();
            stemStudioUseModelBudget('worksheet',12);
            $result = ['draft'=>stemStudioConvertDocument(stemStudioWorksheetAttachment($body['data'] ?? null),
                stemStudioText($body['filename'] ?? '',254,true))];
            break;
        case 'generate':
        case 'generateFromChapter':
            $count = filter_var($body['count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
            if ($count === false) {
                throw new InvalidArgumentException(_('Choose between one and ten questions.'));
            }
            if ($action === 'generateFromChapter') {
                if (!stemStudioModelReady('draft')) {
                    throw new InvalidArgumentException(_('The site administrator has not configured a drafting model.'));
                }
                stemStudioUseModelBudget('book-source', 12);
            }
            $source = match ($action) {
                'generateFromChapter' => stemStudioBookshelfChapter(stemStudioText($body['url'] ?? '', 512, true),
                    stemStudioText($body['chapter'] ?? '', 10, true)),
                default => [],
            };
            $brief = stemStudioText($body['brief'] ?? '', 4000, $action === 'generate');
            $draft = stemStudioGenerateDraft($brief, $count, source: $source);
            if ($source) {
                $draft['sourceLabel'] = $action === 'generateFromChapter'
                    ? sprintf(_('%s · Chapter %s · %s'), $source['book'], $source['chapter'], $source['title']) : $source['title'];
                if ($action === 'generateFromChapter') {
                    $draft['library'] = ['book' => mb_substr($source['book'], 0, 160),
                        'chapter' => mb_substr(sprintf(_('Chapter %s · %s'), $source['chapter'], $source['title']), 0, 160)];
                    $sections = array_column($source['sections'], 'title', 'number');
                    foreach ($draft['questions'] as $index => $question) {
                        if (preg_match('/^\s*(\d+\.\d+)\b/', $question['title'], $match) && isset($sections[$match[1]])) {
                            $draft['questions'][$index]['librarySection'] = mb_substr($match[1] . ' ' . $sections[$match[1]], 0, 160);
                        }
                    }
                }
                $draft = stemStudioNormalizeDraft($draft);
            }
            $result = ['draft' => $draft, 'checks' => stemStudioCheckDraft($DBH, $draft, $canGradeAxes, true)];
            break;
        case 'draftRubrics':
            $qid = $body['qid'] ?? null;
            $questionSetId = $body['questionSetId'] ?? null;
            if (!is_int($qid) || $qid < 1 || !is_int($questionSetId) || $questionSetId < 1) {
                throw new InvalidArgumentException(_('Choose a written question to draft rubrics.'));
            }
            $info = new AssessInfo($DBH, $aid, $cid, 'all', true);
            $result = ['rubrics' => stemStudioDraftRubrics($DBH, $info, $qid, $questionSetId)];
            break;
        case 'check':
        case 'saveDraft':
        case 'repair':
            $draft = stemStudioNormalizeDraft($body['draft'] ?? []);
            $requireRubrics = $action === 'repair' && ($body['requireWrittenRubrics'] ?? false) === true;
            $result = ['checks' => stemStudioCheckDraft($DBH, $draft, $canGradeAxes, $requireRubrics)];
            if ($action === 'repair') {
                $issues = array_values(array_filter($result['checks'], fn($check) => isset($check['error'])));
                if (!$issues) {
                    throw new InvalidArgumentException(_('The engine found no errors to repair.'));
                }
                foreach ($issues as $issue) {
                    $item = $draft['questions'][$issue['index']];
                    if (isset($item['diagram']) || isset($item['worksheetImport']) || !empty($item['variants']) || $item['type']==='plot') {
                        throw new InvalidArgumentException(_('Review imported questions, diagrams and versions directly in the editor.'));
                    }
                }
                // Send only validated draft fields to the model.
                $modelDraft = ['title' => $draft['title'], 'questions' => array_map('stemStudioDraftModelItem', $draft['questions'])];
                $revised = stemStudioGenerateDraft(_('Repair the indicated draft questions.'), count($draft['questions']), $modelDraft, $issues);
                foreach ($issues as $issue) {
                    $index = $issue['index'];
                    $draft['questions'][$index] = array_intersect_key($draft['questions'][$index], ['librarySection' => true, 'sourceLabel' => true])
                        + stemStudioPreserveDraftRubrics($modelDraft['questions'][$index], $revised['questions'][$index]);
                }
                $result = ['draft' => $draft, 'checks' => stemStudioCheckDraft($DBH, $draft, $canGradeAxes, $requireRubrics)];
            }
            if ($action === 'saveDraft') {
                $result['saved'] = stemStudioSave($DBH, $aid, $userid, 'draft', $revision, $draft);
            }
            break;
        case 'saveLibrary':
            $draft = stemStudioNormalizeDraft($body['draft'] ?? []);
            stemStudioRequireActivityReview($draft, ($body['picturesReviewed'] ?? false) === true);
            $result = stemStudioSaveLibrary($DBH, (int)$userid, stemStudioLibraryEntries($DBH, $draft, $canGradeAxes));
            break;
        case 'publish':
            $draft = array_key_exists('draft', $body) ? stemStudioNormalizeDraft($body['draft']) : null;
            stemStudioRequireActivityReview($draft ?? stemStudioLoad($DBH, $aid, $userid, 'draft')['document'] ?? [],
                ($body['picturesReviewed'] ?? false) === true);
            $result = stemStudioPublishDraft($DBH, $cid, $aid, $userid, $revision, $draft);
            break;
        case 'worksheetSource':
            $drawings = ($body['drawings'] ?? null) === 1 ? [] : null;
            $plots = ($body['blankPlots'] ?? false) === true ? [] : null;
            $result = ['worksheet' => stemWorksheetSource($DBH, $cid, $aid, $body, $canGradeAxes, $assessment['name'], $drawings, $plots)];
            if ($drawings) $result['drawings'] = $drawings;
            if ($plots) $result['blankPlots'] = $plots;
            break;
        case 'openWorksheet':
            if (($body['format'] ?? '') === 'myopenstem/worksheet' && in_array($body['version'] ?? null, [1, 2], true) &&
                is_array($body['worksheet'] ?? null)) {
                $result = ['worksheet' => stemStudioValidateWorksheet($body['worksheet'])];
            } elseif (in_array($body['format'] ?? '', ['test-parrot/package', 'test-parrot/question-bank'], true)) {
                require_once '../includes/vendor/vershion/worksheet-package.php';
                $result = ['worksheet' => vershionWorksheet($body)];
            } else {
                throw new InvalidArgumentException(_('Choose a MyOpenSTEM worksheet or a verSHion package.'));
            }
            break;
        case 'checkWorksheet':
        case 'saveWorksheet':
            if (!is_array($body['worksheet'] ?? null)) {
                throw new InvalidArgumentException(_('Invalid worksheet.'));
            }
            $worksheet = stemStudioValidateWorksheet($body['worksheet']);
            $result = $action === 'saveWorksheet'
                ? ['saved' => stemStudioSave($DBH, $aid, $userid, 'worksheet', $revision, $worksheet)]
                : ['worksheet' => stemWorksheetCheck($worksheet, $body)];
            break;
        case 'settings':
            $hints = $body['hints'] ?? 'off';
            if (!in_array($hints, ['off', 'after-try', 'homework'], true) ||
                ($hints !== 'off' && !stemStudioAllowsHints($assessment['submitby'], $assessment['displaymethod'],
                    (int)$assessment['timelimit'], (string)$assessment['password'] !== ''))) {
                throw new InvalidArgumentException(_('AI hints are available on untimed, password-free homework in full, paged, or one-question-at-a-time mode.'));
            }
            $grading = ($body['grading'] ?? false) === true;
            $rubric = stemStudioNormalizeRubricText($body['rubric'] ?? '');
            if ($grading && !stemStudioCanGradeWithAi()) {
                throw new InvalidArgumentException(_('The site administrator must enable the model for response text.'));
            }
            $hasRubricEdits = array_key_exists('rubricOverrides', $body);
            $questions = [];
            if ($hasRubricEdits || ($grading && $rubric === '')) {
                $info = new AssessInfo($DBH, $aid, $cid, 'all', true);
                $questions = stemStudioRubricQuestions($DBH, $info);
            }
            $overrides = $hasRubricEdits ? stemStudioValidateRubricOverrides($body['rubricOverrides'], $questions)
                : $settings['document']['rubricOverrides'];
            $document = ['hints' => $hints, 'grading' => $grading, 'rubric' => $rubric, 'rubricOverrides' => $overrides,
                'hintNotes' => stemStudioText($body['hintNotes'] ?? '', 4000)];
            if ($grading) {
                stemStudioValidateGradingRubrics($document, $questions);
            }
            $result = ['saved' => stemStudioSave($DBH, $aid, 0, 'settings', $revision, $document)];
            break;
        case 'pauseGradeQueue':
            stemGradeQueuePause($DBH, $aid, $userid);
            $result = ['queue' => stemGradeQueueStatus($DBH, $aid, $userid, $settings['revision']), 'revision' => $settings['revision']];
            break;
        case 'gradeList':
        case 'startGradeQueue':
        case 'applyQueuedGrade':
        case 'suggest':
        case 'applyGrade':
            if (!$settings['document']['grading'] ||
                (in_array($action, ['suggest', 'startGradeQueue'], true) && !stemStudioCanGradeWithAi())) {
                throw new InvalidArgumentException(_('AI grading is off for this assessment.'));
            }
            $info = new AssessInfo($DBH, $aid, $cid, 'all');
            if ($action === 'gradeList') {
                $result = ['items' => stemStudioGradeItems($DBH, $info), 'revision' => $settings['revision'],
                    'queue' => stemGradeQueueStatus($DBH, $aid, $userid, $settings['revision'])];
            } else if ($action === 'startGradeQueue') {
                if ($revision !== $settings['revision']) {
                    throw new StemStudioConflict(_('The rubric changed. Reload ungraded responses before continuing.'));
                }
                if (isset($body['target'])) {
                    $target = $body['target'];
                    if (!is_array($target) || !is_int($target['uid'] ?? null) || !is_int($target['question'] ?? null) ||
                        !is_int($target['part'] ?? null) || $target['uid'] < 1 || $target['question'] < 0 || $target['part'] < 0) {
                        throw new InvalidArgumentException(_('Select an eligible written response.'));
                    }
                    $hash = stemStudioText($target['responseHash'] ?? null, 64, true);
                    stemStudioGradeContext($DBH, $info, $target['uid'], $target['question'], $target['part'], $hash);
                    $target['responseHash'] = $hash;
                    $items = [$target];
                } else {
                    $items = stemStudioGradeItems($DBH, $info);
                }
                stemGradeQueueStart($DBH, $aid, $userid, $settings['revision'], $items, isset($body['target']));
                $result = ['queue' => stemGradeQueueStatus($DBH, $aid, $userid, $settings['revision']), 'revision' => $settings['revision']];
            } else if ($action === 'suggest') {
                if ($revision && $revision !== $settings['revision']) {
                    stemStudioJson(['error' => _('The rubric changed. Reload ungraded responses before continuing.'),
                        'rubricChanged' => true], 409);
                    exit;
                }
                $result = ['suggestion' => stemStudioSuggest($DBH, $info, $settings, (int)($body['uid'] ?? 0),
                    (int)($body['question'] ?? -1), (int)($body['part'] ?? -1),
                    isset($body['responseHash']) ? stemStudioText($body['responseHash'], 64, true) : null)];
            } else if ($action === 'applyQueuedGrade') {
                stemGradeQueueApply($DBH, $info, $settings, $userid, stemStudioText($body['token'] ?? '', 40, true),
                    $body['points'] ?? null, stemStudioText($body['feedback'] ?? '', 2000, true));
                $result = ['applied' => true];
            } else {
                stemStudioApply($DBH, $info, $settings, stemStudioText($body['token'] ?? '', 40, true),
                    $body['points'] ?? null, stemStudioText($body['feedback'] ?? '', 2000, true));
                $result = ['applied' => true];
            }
            break;
        default:
            stemStudioJson(['error' => _('Unsupported request.')], 404);
            exit;
    }
    stemStudioJson($result);
} catch (StemStudioModelBudgetExceeded $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    header('Retry-After: ' . $error->retryAfter);
    stemStudioJson(['error' => $error->getMessage()], 429);
} catch (StemStudioConflict $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    stemStudioJson(['error' => $error->getMessage()], 409);
} catch (InvalidArgumentException | RuntimeException $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    if ($error instanceof PDOException) {
        error_log('MyOpenSTEM studio database operation failed');
        stemStudioJson(['error' => _('The studio could not complete the request.')], 500);
    } else {
        stemStudioJson(['error' => $error->getMessage()], 422);
    }
} catch (Throwable $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    error_log('MyOpenSTEM studio request failed: ' . get_class($error));
    stemStudioJson(['error' => _('The studio could not complete the request.')], 500);
}
