<?php
// Only independent worksheet groups may overlap. Each fiber still executes
// its blind solve before its comparison and uses the normal usage meter.
final class StemStudioParallel {
    private static ?Fiber $current=null;

    public static function send(CurlHandle $curl, ?callable $onStart=null): string|false {
        if (self::$current && self::$current===Fiber::getCurrent()) return Fiber::suspend([$curl,$onStart]);
        if ($onStart) $onStart();
        return curl_exec($curl);
    }

    public static function enabled(): bool {
        global $CFG;
        return self::$current===null && StemStudioWorksheetModels::terraPrimary() &&
            !defined('STUDIO_TEST_RELAY') && function_exists('curl_multi_init') &&
            ($CFG['GEN']['stem_worksheet_parallel']??true)===true;
    }

    public static function groups(array $groups, callable $work): Generator {
        if (count($groups)<2 || !self::enabled()) {
            foreach ($groups as $group) yield $work($group);
            return;
        }

        $groups=array_values($groups);
        $multi=curl_multi_init();
        $workers=$pending=$ready=$results=[];
        $next=0;
        $failure=null;
        $throttled=false;
        try {
            // Resume only the workers whose transfers finished. A slow solve
            // must not block another group's comparison or leave a slot idle.
            do {
                $requests=[];
                while ($ready || (!$failure && !$throttled && count($workers)<2 && $next<count($groups))) {
                    if ($ready) {
                        $i=array_key_first($ready);
                        $response=$ready[$i];
                        unset($ready[$i]);
                    } else {
                        $i=$next++;
                        $workers[$i]=new Fiber(fn()=>$work($groups[$i]));
                        $response=null;
                    }
                    $fiber=$workers[$i];
                    self::$current=$fiber;
                    try {
                        $request=$fiber->isStarted()?$fiber->resume($response):$fiber->start();
                        if ($fiber->isTerminated()) {
                            $results[$i]=$fiber->getReturn();
                            unset($workers[$i]);
                        } else {
                            $requests[$i]=$request;
                        }
                    } catch (Throwable $error) {
                        $failure??=$error;
                        unset($workers[$i]);
                    } finally {
                        self::$current=null;
                    }
                }
                // Always let already-dispatched replies reach usage recording.
                // After a failure do not start any queued or follow-up work.
                if (!$failure && !$throttled) foreach ($requests as $i=>[$handle,$onStart]) {
                    try {
                        if (curl_multi_add_handle($multi,$handle)!==CURLM_OK)
                            throw new RuntimeException('Cannot schedule verification');
                        if ($onStart) $onStart();
                        $pending[spl_object_id($handle)]=[$i,$handle];
                    } catch (Throwable $error) {
                        curl_multi_remove_handle($multi,$handle);
                        $failure=$error;
                        break;
                    }
                }
                if (!$pending) break;
                do {
                    if (curl_multi_exec($multi,$running)!==CURLM_OK) throw new RuntimeException('Cannot run verification');
                    while ($info=curl_multi_info_read($multi)) {
                        $id=spl_object_id($info['handle']);
                        [$i,$handle]=$pending[$id];
                        $reply=$info['result']===CURLE_OK ? (curl_multi_getcontent($handle)??false) : false;
                        // The verifier catches a rate limit so that completed
                        // checks can still be saved. Notice it here too, before
                        // a simultaneous success can enqueue its next request.
                        if (curl_getinfo($handle,CURLINFO_HTTP_CODE)===429) {
                            $throttled=true;
                            $ready=[$i=>$reply]+$ready;
                        } else {
                            $ready[$i]=$reply;
                        }
                        curl_multi_remove_handle($multi,$handle);
                        unset($pending[$id]);
                    }
                    if ($ready) break;
                    if (!$running) throw new RuntimeException('Missing verification response');
                    if (curl_multi_select($multi,0.5)<0) usleep(10000);
                } while (true);
            } while ($ready);
        } finally {
            foreach ($pending as [, $handle]) curl_multi_remove_handle($multi,$handle);
            curl_multi_close($multi);
        }
        if ($failure) throw $failure;
        ksort($results);
        yield from $results;
    }
}
