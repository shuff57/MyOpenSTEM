<?php
// Last resort for an over-budget drawing. Only consider a single densely
// sampled function of X using line segments. Keep the original path identity,
// paint, clip, layering and conservative bounds. Never merge separate marks.
function stemStudioSampledStrokeSavings(array &$paths,array &$strokeRadii): int {
    $tolerance=0.015; // Original canvas pixels. Never scale with stroke width.
    $limit=count($paths);
    for ($i=0;$i<$limit;$i++) {
        $path=$paths[$i];
        $d=$path['d'];
        $n=count($d);
        // Require at least four samples per horizontal pixel on average.
        // Only round strokes have a radius independent of changing joins.
        if ($n<2500 || $n>6000 || $path['fill']!==null || !$path['stroke'] ||
            $path['join']!=='round' || $path['cap']!=='round' || $path['lineWidth']<1 ||
            $path['lineWidth']>4 || isset($path['dash']) || isset($path['dashOffset']) ||
            $d[0][0]!=='M' || $d[$n-1][0]!=='L' || $d[$n-1][1]-$d[0][1]>($n-1)/4) continue;

        $fixed=[$n-1=>true];
        $rough=0;
        for ($j=1;$j<$n;$j++) {
            if ($d[$j][0]!=='L' || $d[$j][1]<=$d[$j-1][1]) continue 2;
            $dx=$d[$j][1]-$d[$j-1][1];
            $dy=$d[$j][2]-$d[$j-1][2];
            // Never span long steps or drift across a clipping boundary.
            if ($dx*$dx+$dy*$dy>0.25) {
                $fixed[$j-1]=$fixed[$j]=true;
                $rough++;
            }
            if (isset($path['clip'])) {
                [$l,$t,$w,$h]=$path['clip'];
                [,$x,$y]=$d[$j];
                if (min($x-$l,$y-$t,$l+$w-$x,$t+$h-$y)<=$path['lineWidth']/2+1) $fixed[$j]=true;
            }
            // Keep both ends of plateaus, every extremum and turns >=15°.
            if ($j>=2) {
                if ($py*$dy<=0 && $py!=$dy) $fixed[$j-1]=true;
                if ($py*$dy<0 || abs($px*$dy-$py*$dx)>=0.2679*($px*$dx+$py*$dy)) {
                    $fixed[$j-2]=$fixed[$j-1]=$fixed[$j]=true;
                    $rough++;
                }
            }
            // Irregular paths, scatter and noisy traces stay unmodified.
            if ($rough>$n/20) continue 2;
            $px=$dx;
            $py=$dy;
        }

        $out=[$d[0]];
        for ($start=0;$start<$n-1;$start=$end) {
            [,$x,$y]=$d[$start];
            $end=$start+1;
            // At most eight steps over 1.5 pixels. Check the distance to
            // the chord and allow at most 0.05 px vertically at a given X.
            // Include every original vertex. All the intervening segments
            // stay in the same convex strip. Both coordinates are monotonic
            // here, so projections cover the chord in order.
            while (!isset($fixed[$end]) && $end-$start<8) {
                $dx=$d[$end+1][1]-$x;
                $dy=$d[$end+1][2]-$y;
                $length2=$dx*$dx+$dy*$dy;
                if ($length2>2.25) break;
                for ($j=$start+1;$j<=$end;$j++) {
                    $cross=$dx*($d[$j][2]-$y)-$dy*($d[$j][1]-$x);
                    if (abs($cross)>0.05*$dx || $cross*$cross>$tolerance*$tolerance*$length2) break 2;
                }
                $end++;
            }
            $out[]=$d[$end];
        }
        // Ineligible for a second pass, even if a later mark hits the cap.
        if (count($out)>=2500) continue;
        $paths[$i]['d']=$out;
        // couldCover() must still catch text touched by the original
        // centreline, even at the outside edge of its round stroke.
        $strokeRadii[$i][0]+=$tolerance;
        return $n-count($out);
    }
    return 0;
}
