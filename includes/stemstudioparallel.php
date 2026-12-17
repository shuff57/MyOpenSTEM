<?php
// Only independent worksheet groups may overlap. Each fiber still executes
// its blind solve before its comparison and uses the normal usage meter.
final class StemStudioParallel {
    private static ?Fiber $current=null;

    public static function send(CurlHandle $curl): string|false {
        if (self::$current && self::$current===Fiber::getCurrent()) return Fiber::suspend($curl);
        return curl_exec($curl);
    }

    public static function groups(array $groups, callable $work): Generator {
        global $CFG;
        if (count($groups)<2 || !StemStudioWorksheetModels::terraPrimary() ||
            defined('STUDIO_TEST_RELAY') || !function_exists('curl_multi_init') ||
            ($CFG['GEN']['stem_worksheet_parallel']??true)!==true) {
            foreach ($groups as $group) yield $work($group);
            return;
        }
        foreach (array_chunk($groups,2) as $pair) {
            $fibers=array_map(fn($g)=>new Fiber(fn()=>$work($g)),$pair);
            $multi=curl_multi_init();
            $pending=[];
            try {
                do {
                    foreach ($fibers as $i=>$fiber) {
                        if ($fiber->isTerminated()) continue;
                        self::$current=$fiber;
                        try {
                            $handle=$fiber->isStarted()?$fiber->resume($responses[$i]):$fiber->start();
                        } finally {
                            self::$current=null;
                        }
                        if ($fiber->isSuspended()) {
                            if (curl_multi_add_handle($multi,$handle)!==CURLM_OK) throw new RuntimeException('Cannot schedule verification');
                            $pending[$i]=$handle;
                        }
                    }
                    if (!$pending) break;
                    do {
                        if (curl_multi_exec($multi,$running)!==CURLM_OK) throw new RuntimeException('Cannot run verification');
                        if ($running && curl_multi_select($multi,0.5)<0) usleep(10000);
                    } while ($running);
                    foreach ($pending as $i=>$handle) {
                        $responses[$i]=curl_multi_getcontent($handle)??false;
                        curl_multi_remove_handle($multi,$handle);
                    }
                    $pending=[];
                } while (true);
            } finally {
                foreach ($pending as $handle) curl_multi_remove_handle($multi,$handle);
                curl_multi_close($multi);
            }
            foreach ($fibers as $fiber) yield $fiber->getReturn();
        }
    }
}
