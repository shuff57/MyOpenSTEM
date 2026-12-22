<?php
// One instance belongs to one read-only page and one transcription pass.
// The cache stays in memory. Each task keeps its own prompt, key and audit.
final class StemStudioPageFigures {
    private const LIMIT=24; // maximum visuals accepted by the inventory
    private const CROP_BYTES=4*1024*1024;
    private int $bytes=0;
    private array $crops=[], $traces=[], $assets=[], $renders=[];

    public function __construct(private readonly ?GdImage $image=null) {}

    public function crop(array $box): ?string {
        // Reject numeric strings/floats before keying. A previous valid box
        // cannot cause a malformed rectangle to bypass stemStudioTaskCrop.
        if (!$this->image || !array_is_list($box) || count($box)!==4 || count(array_filter($box,'is_int'))!==4) return null;
        $key=implode(',',$box);
        if (isset($this->crops[$key])) return $this->crops[$key];
        $png=stemStudioTaskCrop($this->image,$box);
        if ($png!==null && count($this->crops)<self::LIMIT && $this->bytes+strlen($png)<=self::CROP_BYTES) {
            $this->bytes+=strlen($png);
            $this->crops[$key]=$png;
        }
        return $png;
    }

    // The schematic reader receives only the crop. An unsupported trace
    // keeps every identical crop static. Exceptions are never cached.
    public function schematic(string $png): ?array {
        $key=hash('sha256',$png);
        if (array_key_exists($key,$this->traces)) return $this->traces[$key];
        $spec=stemStudioReadSchematic($png);
        if (count($this->traces)<self::LIMIT) $this->traces[$key]=$spec;
        return $spec;
    }

    // Even the same crop can represent different grids or transcribed
    // tables. Reuse only the asset ID for an identical, typed render input.
    public function diagram(?array $spec,string $png,string $alt): array {
        // A page with 24 distinct drawings can also have 24 originals.
        // Keep the two independent caches bounded at one entry per visual.
        if ($spec) $cache=&$this->renders;
        else $cache=&$this->assets;
        $key=hash('sha256',$spec ? serialize($spec) : $png);
        $id=$cache[$key]??null;
        if ($id===null) {
            $id=$spec ? stemStudioRenderFigure($spec) : stemStudioSaveImage($png);
            if (count($cache)<self::LIMIT) $cache[$key]=$id;
        }
        return $spec ? ['id'=>$id,'source'=>$spec['id'],'params'=>$spec['params'],'alt'=>$alt]
            : ['id'=>$id,'alt'=>$alt];
    }
}
