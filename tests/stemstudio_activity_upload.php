<?php
// Exercise an interrupted catalog refresh without changing the live files.
if (PHP_SAPI !== 'cli') exit;
$source = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/studio-pictures-' . bin2hex(random_bytes(12));
$images = $temp . '/img/studio';
$module = $temp . '/includes/stemstudiofigurerender.php';
if (!mkdir($images, 0700, true) || !mkdir(dirname($module), 0700)) throw new RuntimeException('Temporary directory failed');
try {
    if (!copy($source . '/includes/stemstudiofigurerender.php', $module)) throw new RuntimeException('Temporary module failed');
    if (!copy($source . '/img/studio/cell-diagram.png', $images . '/cell-diagram.png')) throw new RuntimeException('PNG fixture failed');
    if (($argv[1] ?? '') === 'mismatch') {
        $catalog = file_get_contents($source . '/img/studio/catalog.json');
        $lock = json_decode(file_get_contents($source . '/img/studio/vershion.lock.json'), true, flags: JSON_THROW_ON_ERROR);
        $lock['source']['contract'] .= '-previous';
        file_put_contents($images . '/catalog.json', $catalog);
        file_put_contents($images . '/vershion.lock.json', json_encode($lock, JSON_THROW_ON_ERROR));
    }
    require $module;
    $photo = $source . '/img/quickscience/waves.png';
    $stock = $images . '/cell-diagram.png';
    $localId = 'studio-' . hash_file('sha256', $photo);
    stemStudioCheckActivityPicture($localId, filesize($photo));
    // A stock upload stays blocked, as does ANY attempt to share an
    // activity before the catalog and renderer lock agree again.
    foreach ([['studio-' . hash_file('sha256', $stock), filesize($stock)], [$localId, null]] as [$id, $size]) {
        try {
            stemStudioCheckActivityPicture($id, $size);
            throw new RuntimeException('Expected a library mismatch');
        } catch (InvalidArgumentException $e) {
            if (!str_contains($e->getMessage(), 'matching figure library')) throw $e;
        }
    }
    echo "Unrelated upload accepted, stock upload and activity sharing blocked.\n";
} finally {
    foreach (glob($images . '/*') as $path) unlink($path);
    if (is_file($module)) unlink($module);
    rmdir($images);
    rmdir(dirname($images));
    rmdir(dirname($module));
    rmdir($temp);
}
