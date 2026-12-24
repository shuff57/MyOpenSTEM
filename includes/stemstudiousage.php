<?php
// One private, append-only event stream per import. Capture usage before
// validation so a discarded response and its replacement are both counted.
final class StemStudioUsage {
    public static ?self $active = null;
    public string $stage = 'conversion';
    public readonly string $path;
    private int $sequence = 0;
    private bool $responseTable = false;

    public static function filename(): string {
        return gmdate('Ymd-His').'-'.bin2hex(random_bytes(12)).'.jsonl';
    }

    public function __construct(string $dir, string $provider, ?string $filename = null) {
        $filename ??= self::filename();
        if (basename($filename)!==$filename || !str_ends_with($filename,'.jsonl')) {
            throw new InvalidArgumentException('Invalid usage filename');
        }
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException(_('Cannot open worksheet usage storage.'));
        }
        $this->path = $dir.'/'.$filename;
        $this->write(['version'=>1, 'started'=>time(), 'provider'=>$provider]);
    }

    public function write(array $event): void {
        if (($event['route']??null)==='response-table') $this->responseTable=true;
        // This route has only PHP calls. Store the count independently of
        // the event lines so even a lost last request and reply are visible.
        if ($this->responseTable && isset($event['finished'])) $event['dispatches']=$this->sequence;
        $line = json_encode($event, JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException(_('Cannot record worksheet usage.'));
        }
    }

    public function start(string $model): string {
        $id = 'php-'.(++$this->sequence);
        $this->write(['start'=>$id, 'model'=>$model, 'stage'=>$this->stage]);
        return $id;
    }

    public function end(string $id, int $status, ?array $reply): void {
        $this->write(['end'=>$id, 'status'=>$status, 'model'=>$reply['model']??null,
            'id'=>$reply['id']??null, 'usage'=>$reply['usage']??null]);
    }
}
