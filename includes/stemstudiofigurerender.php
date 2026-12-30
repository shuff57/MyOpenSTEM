<?php
// Editable figures have their own locked runtime. The worksheet converter
// and its private AI configuration never run during preview or editing.
const STEM_STUDIO_FIGURE_ENGINE = '/opt/vershion-figures/figures';

// Read once so the browser cache key and renderer contract describe the
// same bytes, including when a reader overlay has just been installed.
function stemStudioFigureLibrary(): array {
    static $library;
    if (isset($library)) return $library;
    $path = __DIR__.'/../img/studio/catalog.json';
    $bytes = is_readable($path) ? file_get_contents($path) : false;
    $catalog = $bytes === false ? null : json_decode($bytes, true, 64);
    if (!is_array($catalog['figures'] ?? null)) {
        // A damaged library must not lock teachers out of unrelated drafts.
        return $library = ['catalog'=>[], 'version'=>''];
    }
    return $library = ['catalog'=>$catalog, 'version'=>substr(hash('sha256', $bytes), 0, 16)];
}

function stemStudioFigureCatalog(): array {
    return stemStudioFigureLibrary()['catalog'];
}

// During a partial refresh either manifest may be missing. Check both
// surviving indexes and the installed PNGs before accepting an ordinary
// upload. Never identify a picture by the teacher's filename.
function stemStudioMatchesLibraryPng(string $digest, int $size, array $catalog, array $lock): bool {
    if (in_array('vs-' . $digest, (array)($catalog['figureImages'] ?? []), true) ||
        in_array($digest, (array)($lock['retained'] ?? []), true) ||
        in_array($digest, array_column((array)($lock['ids'] ?? []), 'png'), true)) return true;
    foreach (glob(__DIR__ . '/../img/studio/*.png') ?: [] as $path) {
        if (is_readable($path) && filesize($path) === $size && hash_file('sha256', $path) === $digest) return true;
    }
    return false;
}

// Targets refer to the original pixels. Do not regenerate or reposition
// them. Check the incoming PNG before GD normalization changes its digest,
// and check stored IDs again at both exits from the private draft.
function stemStudioCheckActivityPicture(string $id, ?int $uploadSize = null): void {
    static $marked;
    if (!isset($marked)) {
        $catalog = stemStudioFigureCatalog();
        $path = __DIR__ . '/../img/studio/vershion.lock.json';
        $lock = is_readable($path) ? json_decode(file_get_contents($path), true) : null;
        if (empty($catalog['vershion']['contract']) || ($lock['source']['contract'] ?? null) !== $catalog['vershion']['contract'] ||
            !is_array($lock['retained'] ?? null) || !is_array($catalog['figureImages'] ?? null)) {
            // Keep unrelated uploads working. Only the original file upload
            // supplies a size. Both publication paths require a valid library.
            if ($uploadSize !== null && !stemStudioMatchesLibraryPng(substr($id, 7), $uploadSize, $catalog, (array)$lock)) return;
            throw new InvalidArgumentException(_('Reload the matching figure library and check the draft again.'));
        }
        $marked = [];
        foreach ($catalog['figureImages'] as $name => $asset) {
            // Mirror the default studentEdits switches in the figure editor.
            foreach ($catalog['figures'][$name][3] as [$label, $kind, , $initial, $meta]) {
                if (isset($meta['student'])) {
                    [$from, $to] = $meta['student'];
                    if ($initial === $to || ($from && !in_array($initial, $from, true))) continue;
                } elseif ($kind !== 'bool' || !$initial || !preg_match('/\banswer(?:s| key)?\b/i', $label)) {
                    continue;
                }
                $marked[$name] = $marked[$asset] = $marked['studio-' . substr($asset, 3)] = true;
                if (isset($lock['retained'][$name])) $marked['studio-' . $lock['retained'][$name]] = true;
                break;
            }
        }
    }
    if (isset($marked[$id])) {
        throw new InvalidArgumentException(_('This picture has answer labels enabled. Hide answers on a student copy before using it.'));
    }
}

function stemStudioRequireActivityReview(array $draft, bool $reviewed): void {
    foreach ($draft['questions'] ?? [] as $item) {
        $pictures = match ($item['type'] ?? '') {
            'figuretarget' => [$item['targetImage'] ?? []],
            'figureviews' => $item['views'] ?? [],
            default => []
        };
        if (!is_array($pictures)) throw new InvalidArgumentException(_('Check the activity pictures.'));
        foreach ($pictures as $picture) {
            if (!is_string($picture['id'] ?? null)) throw new InvalidArgumentException(_('Check the activity pictures.'));
            stemStudioCheckActivityPicture($picture['id']);
            if (!$reviewed) throw new InvalidArgumentException(_('Check the activity pictures for visible answers and teacher notes.'));
        }
    }
}

function stemStudioFigureReady(): bool {
    static $ready;
    if (isset($ready)) return $ready;
    $source = dirname(STEM_STUDIO_FIGURE_ENGINE).'/source.json';
    if (!is_executable(STEM_STUDIO_FIGURE_ENGINE) || !is_readable($source)) return false;
    $package = json_decode(file_get_contents($source), true);
    $expected = stemStudioFigureCatalog()['vershion'] ?? null;
    if (!is_array($package) || !is_array($expected)) return false;
    ksort($package);
    ksort($expected);
    if (($expected['schema'] ?? null) !== 2 || empty($expected['contract']) || $package !== $expected) return false;
    // The manifest and executable can get separated during a partial
    // installation. Test the binary's embedded contract before model work.
    $probe = proc_open(['/usr/bin/timeout','-k','1','3','/usr/bin/prlimit','--as=4294967296','--',
        STEM_STUDIO_FIGURE_ENGINE,'verify',$expected['contract']],
        [['file','/dev/null','r'],['file','/dev/null','w'],['file','/dev/null','w']],
        $pipes, dirname($source), ['PATH'=>'/usr/bin:/bin']);
    return $ready = is_resource($probe) && proc_close($probe) === 0;
}

function stemStudioRequireFigureContract(array $body): void {
    $expected = stemStudioFigureCatalog()['vershion']['contract'] ?? null;
    if (!is_string($expected) || $expected === '' || ($body['contract'] ?? null) !== $expected) {
        throw new InvalidArgumentException(_('The figure library has changed. Reload Studio before editing.'));
    }
}

function stemStudioRequireWorksheetRuntimes(): void {
    if (!stemStudioFigureReady() || !is_executable(STEM_STUDIO_ENGINE)) {
        throw new InvalidArgumentException(_('Ask the administrator to install matching worksheet and figure runtimes before importing.'));
    }
}

function stemStudioFigureSettings(string $id, $params): string {
    $definitions = stemStudioFigureCatalog()['figures'][$id][3] ?? [];
    if (!$definitions || !is_array($params) || ($params && array_is_list($params))) {
        throw new InvalidArgumentException(_('Choose an editable figure.'));
    }
    // Current dot plots include this internal marker even when omitted.
    if ($id === 'dot-plot' && ($params['dot_layout'] ?? null) === true) unset($params['dot_layout']);
    foreach ($params as $key => $value) {
        $meta = $definitions[$key][4] ?? [];
        $valid = match ($meta['type'] ?? '') {
            'bool' => is_bool($value),
            'color' => is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value),
            'text' => is_string($value) && mb_strlen($value) <= 500,
            'long','list','data' => is_string($value) && mb_strlen($value) <= 24000,
            'choice' => is_string($value) && in_array($value, $meta['options'], true),
            'float','int' => (is_int($value) || ($meta['type'] === 'float' && is_float($value))) &&
                is_finite($value) && $value >= $meta['min'] && $value <= $meta['max'],
            default => false,
        };
        if (!$valid) {
            throw new InvalidArgumentException(_('Check the figure parameter').' '.mb_substr((string)$key, 0, 80));
        }
    }
    // JSON objects without entries decode as [] in PHP. The engine always
    // takes an object, including for the unedited opening state.
    $json = json_encode((object)$params, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (strlen($json) > 60000) throw new InvalidArgumentException(_('Choose a smaller set of figure settings.'));
    return $json;
}

function stemStudioRenderFigure(array $body): string {
    $id = stemStudioSaveImage(stemStudioRenderPng($body));
    if (stemStudioStudentSettings($body['id'], $body['params'])) {
        stemStudioRememberStudentRender(stemStudioStudentRenderKey($body['id'], $body['params'], $id));
    }
    return $id;
}

function stemStudioFigurePreview(array $body): array {
    $labels = [];
    $png = stemStudioEncodePng(stemStudioRenderPng($body, $labels));
    return ['png'=>base64_encode($png), 'labels'=>(object)$labels];
}

// Only Apply writes to qimages. The preview also returns the current field
// labels for controls whose meaning depends on the selected setup.
function stemStudioRenderPng(array $body, ?array &$labels = null): string {
    $id = stemStudioText($body['id'] ?? '', 90, true);
    $json = stemStudioFigureSettings($id, $body['params'] ?? null);
    $contract = stemStudioFigureCatalog()['vershion']['contract'] ?? '';
    if (!stemStudioFigureReady() || (array_key_exists('contract', $body) && $body['contract'] !== $contract)) {
        throw new RuntimeException(_('The figure library and renderer must match. Reload Studio or ask the administrator to check the installation.'));
    }
    return stemStudioWorkspace(function ($dir) use ($id, $json, $contract, &$labels) {
        if (file_put_contents("$dir/params.json", $json) !== strlen($json)) {
            throw new RuntimeException(_('Could not prepare the figure settings.'));
        }
        $proc = proc_open(['/usr/bin/timeout','-k','3','15', '/usr/bin/prlimit', '--as=4294967296',
            '--fsize=67108864', '--', STEM_STUDIO_FIGURE_ENGINE, $labels === null ? 'render' : 'preview', $id, $contract],
            [['file',"$dir/params.json",'r'], ['file',"$dir/render.png",'w'], ['file','/dev/null','w']],
            $pipes, $dir, ['CHEAPIMPORT_CLIP_CHECK'=>'1', 'PATH'=>'/usr/bin:/bin', 'HOME'=>$dir]);
        if (!is_resource($proc) || proc_close($proc) !== 0) {
            if ($id === 'bar-chart') {
                throw new InvalidArgumentException(_('Check each category and enter its count in digits.'));
            }
            if ($id === 'scatterplot') {
                throw new InvalidArgumentException(_('Include every point in the axis ranges. Enter one pair of numbers per row or clear the data for a blank plot.'));
            }
            if ($id === 'residual-plot') {
                throw new InvalidArgumentException(_('Enter one pair of numbers per row and use at least two different x values.'));
            }
            throw new RuntimeException(_('Could not draw the figure. Check the settings and try again.'));
        }
        $png = file_get_contents("$dir/render.png");
        $info = $png === false ? false : @getimagesizefromstring($png);
        if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] * $info[1] > 16000000) {
            throw new InvalidArgumentException(_('Choose a smaller figure up to 16 megapixels.'));
        }
        if ($labels !== null) {
            $labels = json_decode(file_get_contents("$dir/labels.json"), true, 8, JSON_THROW_ON_ERROR);
        }
        return $png;
    });
}
