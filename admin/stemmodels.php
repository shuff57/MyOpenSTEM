<?php

require_once '../init.php';
require_once '../includes/stemstudio.php';

if (!stemStudioCanManageModels($userid ?? 0, $myrights ?? 0)) {
    http_response_code(403);
    echoSimplePage(_('Site AI model settings require administrator access.'), _('AI models'));
    exit;
}
require_once '../includes/stemstudiofigurereview.php';
$usageRoot = $CFG['GEN']['stem_import_usage_dir'] ?? '';
$pagetitle = _('AI models');
$tasks = stemStudioModelTasks();
$providers = ['claude' => _('Claude'), 'openai' => _('OpenAI'), 'ollama' => _('Ollama')];
$settings = stemStudioModelSettings();
$token = $_SESSION['stem_model_settings_token'] ??= bin2hex(random_bytes(32));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
        http_response_code(403);
        echoSimplePage(_('Reload the AI model settings and try again.'), $pagetitle);
        exit;
    }
    try {
        if (isset($_POST['figureReview'])) {
            $id = $_POST['figureReview'];
            $issue = filter_var($_POST['issue']??null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
            $decision = $_POST['decision']??null;
            if (!$usageRoot || !is_string($id) || $issue===false || !is_string($decision) ||
                !stemStudioClassifyFigure($usageRoot,$id,$issue,$decision)) {
                throw new InvalidArgumentException(_('Could not update this figure. Reload the review list and try again.'));
            }
            $month = substr($id,0,4).'-'.substr($id,4,2);
            $offset = max(0,(int)($_POST['offset']??0));
            header("Location: $imasroot/admin/stemmodels.php?month=$month&offset=$offset&reviewed=1#figure-reviews",true,303);
            exit;
        }
        $revision = filter_var($_POST['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($revision === false) {
            throw new InvalidArgumentException(_('Reload the AI model settings and try again.'));
        }
        $models = [];
        foreach ($tasks as $task => $label) {
            $value = $_POST['model'][$task] ?? null;
            if ($value === '') {
                $models[$task] = ['provider' => '', 'model' => ''];
                continue;
            }
            if (!is_string($value) || !preg_match('~^(claude|openai|ollama)\|([A-Za-z0-9][A-Za-z0-9_./:@+\-]{0,159})$~D', $value, $match)) {
                throw new InvalidArgumentException(sprintf(_('Choose an available model for %s.'), $label));
            }
            $selection = ['provider' => $match[1], 'model' => $match[2]];
            if ($selection !== $settings['document'][$task] && !stemStudioProviderReady($selection['provider'])) {
                throw new InvalidArgumentException(sprintf(_('%s needs a connection before it can run this task.'), $providers[$match[1]]));
            }
            $models[$task] = $selection;
        }
        $DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        stemStudioSave($DBH, 0, 0, 'models', $revision, $models);
        header('Location: ' . $imasroot . '/admin/stemmodels.php?saved=1', true, 303);
        exit;
    } catch (StemStudioConflict $exception) {
        http_response_code(409);
        $error = $exception->getMessage();
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('MyOpenSTEM AI model settings could not be saved');
        http_response_code(500);
        $error = _('The AI model settings could not be saved. Try again.');
    }
}

$catalog = [];
$unavailable = [];
foreach ($providers as $id => $label) {
    if (!stemStudioProviderReady($id)) {
        $unavailable[] = sprintf(_('%s is disconnected.'), $label);
        continue;
    }
    try {
        $catalog[$id] = stemStudioAvailableModels($id);
    } catch (RuntimeException $exception) {
        $catalog[$id] = [];
        $unavailable[] = sprintf(_('The %s model list is temporarily unavailable.'), $label);
    }
}
foreach ($settings['document'] as $selection) {
    if ($selection['model'] !== '') {
        $catalog[$selection['provider']][] = $selection['model'];
    }
}
$placeinhead = '<link rel="stylesheet" href="' . $staticroot . '/course/stemstudio.css?v=122906">';
require_once '../header.php';
?>
<div class="breadcrumb"><?= $breadcrumbbase ?> <?= _('AI models') ?></div>
<div class="stem-studio">
    <h1><?= _('AI models') ?></h1>
    <div class="studio-panel">
        <p><?= _('The selected models serve all MyOpenSTEM accounts. Educators control which AI features are enabled in each assessment.') ?></p>
        <?php if (isset($_GET['saved'])) { ?><p role="status"><?= _('Site-wide model settings saved.') ?></p><?php } ?>
        <?php if ($error !== '') { ?><p role="alert" class="studio-error"><?= Sanitize::encodeStringForDisplay($error) ?></p><?php } ?>
        <?php foreach ($unavailable as $message) { ?><p><?= Sanitize::encodeStringForDisplay($message) ?></p><?php } ?>
        <form method="post" action="stemmodels.php">
            <input type="hidden" name="token" value="<?= $token ?>">
            <input type="hidden" name="revision" value="<?= $settings['revision'] ?>">
            <div class="studio-fields">
                <?php foreach ($tasks as $task => $label) {
                    $selection = $settings['document'][$task];
                    $selected = $selection['model'] === '' ? '' : $selection['provider'] . '|' . $selection['model'];
                ?>
                <label><?= $label ?>
                    <select name="model[<?= $task ?>]">
                        <option value="" <?= $selected === '' ? 'selected' : '' ?>><?= _('Disabled') ?></option>
                        <?php foreach ($providers as $provider => $providerLabel) {
                            $available = array_unique($catalog[$provider] ?? []);
                            if (!$available) { continue; }
                        ?>
                        <optgroup label="<?= $providerLabel ?>">
                            <?php foreach ($available as $model) {
                                $value = $provider . '|' . $model;
                            ?>
                            <option value="<?= Sanitize::encodeStringForDisplay($value) ?>" <?= $selected === $value ? 'selected' : '' ?>>
                                <?= Sanitize::encodeStringForDisplay($model) ?>
                            </option>
                            <?php } ?>
                        </optgroup>
                        <?php } ?>
                    </select>
                </label>
                <?php } ?>
            </div>
            <p><?= _('Rubric grading sends the written response and rubric to the selected grading model.') ?></p>
            <button type="submit" class="studio-primary"><?= _('Save model choices') ?></button>
        </form>
    </div>
    <?php
    if (!empty($CFG['GEN']['stem_import_usage_dir'])) {
        require_once '../includes/stemstudiocost.php';
        $period = $_GET['month'] ?? '';
        if (!is_string($period) || !preg_match('/^[0-9]{4}-(?:0[1-9]|1[0-2])$/D',$period)) {
            $period = gmdate('Y-m');
        }
        $files = glob($CFG['GEN']['stem_import_usage_dir'].'/'.str_replace('-','',$period).'*.jsonl') ?: [];
        $usage = stemStudioCostSummary($files);
        $usd = static fn($nano) => '$'.number_format($nano/1e9, 6, '.', ',');
    ?>
    <section class="studio-panel">
        <h2><?= _('Worksheet import costs') ?></h2>
        <form method="get" action="stemmodels.php">
            <label><?= _('Month (UTC)') ?> <input type="month" name="month" value="<?= $period ?>"></label>
            <button type="submit"><?= _('View month') ?></button>
        </form>
        <p><?= sprintf(_('Recorded API cost at standard rates: %s USD across %d imports.'),$usd($usage['nano']),$usage['imports']) ?></p>
        <?php if ($usage['incomplete']) { ?>
            <p role="status"><?= sprintf(_('%d imports are in progress or have unpriced calls. The recorded total may be low.'),$usage['incomplete']) ?></p>
        <?php } ?>
        <?php if ($usage['failed']) { ?>
            <p><?= sprintf(_('%d failed imports with complete usage are included in the total.'),$usage['failed']) ?></p>
        <?php } ?>
        <?php if ($usage['complete']) { ?>
            <p><?= sprintf(_('Average per successful worksheet: %s across %d fully measured imports (%d pages, %d questions).'),
                $usd($usage['successNano']/$usage['complete']),$usage['complete'],$usage['pages'],$usage['questions']) ?></p>
        <?php } ?>
        <?php if ($files) { ?>
            <table class="generaltable">
                <caption><?= _('Most recent imports · USD') ?></caption>
                <thead><tr><?php foreach ([_('Started (UTC)'),_('Pages'),_('Questions'),_('Calls'),_('Recorded cost'),_('Status')] as $heading) { ?>
                    <th scope="col"><?= $heading ?></th>
                <?php } ?></tr></thead>
                <tbody>
                <?php foreach (array_slice(array_reverse($files),0,10) as $path) {
                    $record = stemStudioImportCost($path);
                ?>
                    <tr><td><?= gmdate('Y-m-d H:i:s',$record['started']) ?> · <?= htmlspecialchars(substr(basename($path,'.jsonl'),-6)) ?></td>
                        <td><?= $record['pages'] ?></td><td><?= $record['questions'] ?></td>
                        <td><?= $record['attempts'] ?></td><td><?= $usd($record['nano']) ?></td>
                        <td><?= $record['issues'] ? _('Incomplete usage') : ($record['success'] ? _('Complete') : _('Failed')) ?></td></tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } ?>
        <p><?= _('Uses provider token counts. Excludes hosting, taxes, credits and negotiated discounts.') ?></p>
    </section>
    <?php
    $reasons = stemStudioFigureReasons();
    $decisions = stemStudioFigureDecisions();
    $offset = max(0,(int)($_GET['offset']??0));
    $reviews = [];
    $total = $open = $gaps = 0;
    $logs = glob($usageRoot.'/figure-reviews/'.str_replace('-','',$period).'*.json') ?: [];
    foreach (array_reverse($logs) as $log) {
        $id = basename($log,'.json');
        if (!stemStudioFigureReviewId($id)) continue;
        foreach (stemStudioReadFigureIssues($log) as $index=>$row) {
            $decision = $row['decision']??'open';
            if (!isset($reasons[$row['reason']??''],$decisions[$decision])) continue;
            if ($decision==='open') $open++;
            if ($decision==='gap') $gaps++;
            if ($total >= $offset && count($reviews)<25) $reviews[] = [$id,$index,$row,$decision];
            $total++;
        }
    }
    ?>
    <section class="studio-panel" id="figure-reviews">
        <h2><?= _('Worksheet figure reviews') ?> · <?= $period ?></h2>
        <?php if (isset($_GET['reviewed'])) { ?><p role="status"><?= _('Review saved.') ?></p><?php } ?>
        <p><?= sprintf(_('%d flagged figures · %d awaiting review · %d confirmed catalog gaps'),$total,$open,$gaps) ?></p>
        <p><?= _('Check the original worksheet and other available generators before confirming a catalog gap. Item numbers follow source order on the page. Reviews do not change assignments.') ?></p>
        <?php foreach ($reviews as [$id,$index,$row,$decision]) { ?>
            <details>
                <summary><?= htmlspecialchars(substr($id,0,15).' · '.substr($id,-6)) ?>
                    · <?= sprintf(_('Page %d, item %d'),$row['page'],$row['item']) ?>
                    <?= empty($row['part'])?'':sprintf(_('part %d'),$row['part']) ?>
                    <?= empty($row['choice'])?'':sprintf(_('choice %d'),$row['choice']) ?>
                    · <?= $reasons[$row['reason']] ?> · <?= $decisions[$decision] ?></summary>
                <?php if ($decision==='open') { ?><p><?= htmlspecialchars(stemStudioFigureTriage($row['reason'])) ?></p><?php } ?>
                <p><?= htmlspecialchars($row['generator']??'') ?>
                    <?= ['none'=>_('No image'),'crop'=>_('Original crop'),'editable'=>_('Editable drawing')][$row['result']]??'' ?></p>
                <form method="post">
                    <input type="hidden" name="figureReview" value="<?= $id ?>">
                    <input type="hidden" name="issue" value="<?= (int)$index ?>">
                    <input type="hidden" name="offset" value="<?= $offset ?>">
                    <input type="hidden" name="token" value="<?= $token ?>">
                    <label><?= _('Review outcome') ?>
                        <select name="decision">
                            <?php foreach ($decisions as $value=>$label) { ?>
                                <option value="<?= $value ?>" <?= $value===$decision?'selected':'' ?>><?= $label ?></option>
                            <?php } ?>
                        </select>
                    </label>
                    <button type="submit"><?= _('Save review') ?></button>
                </form>
            </details>
        <?php } ?>
        <?php if ($offset>0) { ?><a href="?month=<?= $period ?>&amp;offset=<?= max(0,$offset-25) ?>#figure-reviews"><?= _('Newer figures') ?></a><?php } ?>
        <?php if ($offset+25<$total) { ?><a href="?month=<?= $period ?>&amp;offset=<?= $offset+25 ?>#figure-reviews"><?= _('Older figures') ?></a><?php } ?>
    </section>
    <?php } ?>
</div>
<?php require_once '../footer.php'; ?>
