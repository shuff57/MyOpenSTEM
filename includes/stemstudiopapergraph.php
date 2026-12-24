<?php
// Only the student worksheet pass requests paper diagrams. The native
// question macros supply starting geometry, never a response or a solution.
function stemStudioPaperRender(PDO $db, array $source, int $seed, array &$figures): array {
    $previous = $GLOBALS['stemStudioPaperGraph'] ?? null;
    $paper = new StemStudioPaperGraph($figures);
    $GLOBALS['stemStudioPaperGraph'] = $paper;
    try {
        $render = stemStudioRender($db, $source, $seed, false, false);
        if (empty($render['errors'])) $figures = $paper->figures;
        return $render;
    } finally {
        if ($previous === null) unset($GLOBALS['stemStudioPaperGraph']);
        else $GLOBALS['stemStudioPaperGraph'] = $previous;
    }
}

final class StemStudioPaperGraph {
    private int $remaining;

    public function __construct(public array $figures) {
        $this->remaining = 2000000 - array_sum(array_map(static fn($figure) => strlen($figure['data']), $figures));
    }

    private static function text(string $value): string {
        // Macro results still pass through the question interpreter.
        return strtr(htmlspecialchars($value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'),
            [chr(36) => '&#36;', chr(96) => '&#96;']);
    }

    private function diagram(string $instructions, string $alt, callable $draw,
            string $fallback = '<p>Use a separate sheet of graph paper.</p>'): string {
        // Keep the numeric directions usable even without GD or when a sheet
        // has exhausted the existing embedded-media allowance.
        if (function_exists('imagecreate') && function_exists('imagepng')) {
            $plot = $draw();
            $png = $plot->png();
            if ($png !== '') {
                $id = hash('sha256', $png);
                $data = base64_encode($png);
                if (!isset($this->figures[$id]) && count($this->figures) < 150 && strlen($data) <= $this->remaining) {
                    $this->figures[$id] = stemStudioWorksheetFigure($id, $data);
                    $this->remaining -= strlen($data);
                }
                if (isset($this->figures[$id])) {
                    $fallback = '<div class="studio-diagram"><img src="#stem-worksheet-figure-'.$id.
                        '" alt="'.self::text($alt).'" style="width:'.$plot->displayWidth().'px;max-width:100%;height:auto"></div>';
                }
            }
        }
        return '<div>'.$instructions.$fallback.'</div>';
    }

    private static function graphAxes(array $model): array {
        $axes = $description = [];
        foreach (['x','y'] as $k => $name) {
            $axis = $model['public'][$name];
            [$lo,$hi,$step] = $model['axes'][$k];
            $axes[] = [$lo/1000, $hi/1000, $step/1000, $axis['divisions'], $axis['label']];
            $title = $axis['label'] === $name ? 'The '.$name.' axis runs' : 'The '.$name.' axis shows '.$axis['label'];
            $description[] = $title.' from '.($lo/1000).' to '.($hi/1000).' in steps of '.($step/1000).'.';
        }
        return [$axes, implode(' ', $description)];
    }

    public function segments($labels, $graph): string {
        $model = figuresegmentsmodel($labels, $graph);
        if (!$model) return '';
        [$axes, $bounds] = self::graphAxes($model);
        $vertices = $model['public']['vertices'];
        $pairs = [];
        foreach ($vertices as $i => [$x,$y]) $pairs[] = $labels[$i].' ('.$x.', '.$y.')';
        $line = 'The line connects '.implode(', ', $pairs).' in order.';
        $directions = $model['public']['pick'] === 'one'
            ? 'Choose one segment. Write its two endpoint letters together.'
            : 'Choose all matching segments. Write the two endpoint letters together for each segment. Separate pairs with commas.';
        $instructions = '<p>'.self::text($bounds).'</p><p>'.$line.'</p><p>'.$directions.
            ' Either direction works. Use each segment only once.</p>';
        return $this->diagram($instructions, 'Line graph. '.$bounds.' '.$line,
            static function () use ($axes, $labels, $vertices) {
                $plot = new StemStudioPaperGrid($axes[0], $axes[1], 820, 560);
                foreach ($vertices as $i => $pair) {
                    if ($i) $plot->line($vertices[$i-1], $pair);
                }
                $plot->marks(array_combine(str_split($labels), $vertices), true);
                return $plot;
            });
    }

    public function sketch(array $spec): string {
        if ($spec['mode']==='freehand') {
            return '<div class="studio-paper-sketch" style="height:14em;border:1px solid #888">&nbsp;</div>';
        }
        $bounds=sprintf(_('The x-axis runs from %1$d to %2$d and the y-axis from %3$d to %4$d. Each square is one unit.'),
            $spec['xmin'],$spec['xmax'],$spec['ymin'],$spec['ymax']);
        $dx=$spec['xmax']-$spec['xmin'];
        $dy=$spec['ymax']-$spec['ymin'];
        $open=($spec['openFrame']??false)===true;
        $size=intdiv(720,max($dx,$dy)+($open?2:0));
        return $this->diagram('<p>'.self::text($bounds).'</p>',_('Coordinate grid.').' '.$bounds,
            static fn()=>new StemStudioPaperGrid([$spec['xmin'],$spec['xmax'],1,1,'x'],
                [$spec['ymin'],$spec['ymax'],1,1,'y'],$dx*$size,$dy*$size,false,$spec['labelStride']??null,$open?$size:0));
    }

    public function points($labels, $min, $max, ?array $graph = null): string {
        if (!is_string($labels) || !preg_match('/^[A-Z]{1,12}$/D', $labels) ||
            count(array_unique(str_split($labels))) !== strlen($labels)) return '';
        if ($graph === null) {
            if (!is_int($min) || !is_int($max) || $max < 2 || $max > 10 || ($min !== 0 && $min !== -$max)) return '';
            $letters = implode(', ', str_split($labels));
            $bounds = 'Both axes run from '.$min.' to '.$max.'. Each square is one unit.';
            return $this->diagram('<p>Plot and label '.$letters.'. '.$bounds.'</p>', 'Coordinate grid. '.$bounds,
                static fn() => new StemStudioPaperGrid([$min,$max,1,1,'x'], [$min,$max,1,1,'y'], 640, 640));
        }
        $model = figurepointsgraphmodel($graph);
        if (!$model || count($model['locks']) !== strlen($labels)) return '';
        [$axes, $bounds] = self::graphAxes($model);
        $pairs = [];
        $locks = $model['public']['locks'];
        $connect = $model['public']['connect'] ?? true;
        foreach ($locks as $i => [$x,$y]) $pairs[] = $labels[$i].' ('.($x ?? '____').', '.($y ?? '____').')';
        $instructions = '<p>'.self::text($bounds).'</p><p>Plot and label the missing points. '.
            ($connect ? 'Join consecutive points in order.' : 'Leave the points unconnected.').
            ' Keep the given coordinates.</p><p>'.implode(' &nbsp; ', $pairs).'</p>';
        return $this->diagram($instructions, 'Coordinate grid. '.$bounds.' '.implode(', ', $pairs),
            static function () use ($axes, $labels, $locks, $connect) {
                // Keep isolated coordinate exercises square, as in the player.
                $plot = new StemStudioPaperGrid($axes[0], $axes[1], $connect ? 820 : 640, $connect ? 560 : 640);
                $fixed = [];
                foreach ($locks as $i => $pair) {
                    if (in_array(null, $pair, true)) continue;
                    $fixed[$labels[$i]] = $pair;
                    if ($connect && $i > 0 && isset($fixed[$labels[$i-1]])) {
                        $plot->line($locks[$i-1], $pair);
                    }
                }
                $plot->marks($fixed);
                return $plot;
            });
    }

    public function molecule(array $model, array $checks, $target): string {
        // Only the numbered public geometry reaches paper. Keep the same
        // atom identifiers in every view and give a usable text alternative.
        require_once __DIR__.'/stemstudiopapermolecule.php';
        $instructions='<p><strong>'.self::text($model['name']).'</strong> · '.
            'Use the numbered outer atoms and the bonds to the central atom.</p>';
        $drawing=new StemStudioPaperMolecule($model);
        $description=$drawing->description();
        $legend='Solid wedges point toward you and striped wedges point away. A line lies near the page. '.
            'Use the 3D structure. Angles appear distorted on paper.';
        if (!empty($model['lone'])) $legend.=' Each pair of dots shows two nonbonding electrons on the central atom.';
        $instructions.='<p>'.self::text($legend).'</p>';
        $picture=$this->diagram($instructions,$description,static fn()=>$drawing,
            '<p>'.self::text($description).'</p>');
        $questions='';
        foreach ($checks as $check) {
            $line=match ($check) {
                'shape'=>'Molecular shape ________________________',
                'geometry'=>'Electron geometry ________________________',
                'lone'=>'Number of lone pairs on the central atom ______',
                'angle'=>'Choose atoms _____ and _____. Their bond angle at the central atom is ______°.',
                'pair'=>'Two atoms forming '.self::text((string)$target).'° at the central atom are _____ and _____.',
            };
            $questions.='<p>'.$line.'</p>';
        }
        return '<div class="studio-molecule-paper">'.$picture.$questions.'</div>';
    }

    public function outline($start, $show): string {
        $measure = figuregridmeasure($start);
        if (!$measure) return '';
        $positions = implode(', ', $start);
        $directions = 'Rows count down and columns count right from 0 to 16. Each square is one unit. '.
            'Starting at the arrow, alternate row and column. Initial positions in order are '.$positions.'.';
        $instructions = '<p>Draw your new outline on the grid. Keep the direction of each side. '.
            'Sides cannot cross or overlap.</p><p>'.$directions.'</p>';
        if ($show) $instructions .= '<p>Starting area '.$measure['area'].' square units. Starting perimeter '.
            $measure['perimeter'].' units.</p>';
        return $this->diagram($instructions, 'Starting outline. '.$directions, static function () use ($start) {
            $plot = new StemStudioPaperGrid([0,16,1,2,'Column'], [0,16,1,2,'Row'], 640, 640, true);
            $vertices = [];
            foreach ($start as $i => $position) {
                $previous = $start[($i+count($start)-1)%count($start)];
                $vertices[] = $i%2 ? [$position,$previous] : [$previous,$position];
            }
            foreach ($vertices as $i => $point) $plot->line($point, $vertices[($i+1)%count($vertices)], true);
            $plot->arrow($vertices[0], $vertices[1]);
            return $plot;
        });
    }

    public function triangle($base, $offset, $height, $show): string {
        $valid = static fn($v) => (is_float($v) || is_int($v)) && is_finite($v) && round($v,2) == $v;
        if (!is_int($base) || $base < 1 || $base > 100 || !$valid($offset) || !$valid($height) ||
            $offset < -$base || $offset > 2*$base || $height < 0 || $height > 2*$base) return '';
        $step = $base === 1 ? 0.1 : ($base < 5 ? 0.5 : ($base <= 10 ? 1 : $base/10));
        $start = 'The fixed base runs from A (0, 0) to C ('.$base.', 0). B starts at ('.$offset.', '.$height.').';
        $instructions = '<p>'.$start.' The dashed sides show the starting triangle. '.
            'Draw the new triangle and write the new coordinates of B.</p><p>Use an offset from -'.$base.' to '.(2*$base).
            ' and a height from 0 to '.(2*$base).'. Each square is '.$step.($step == 1 ? ' unit.' : ' units.').
            ' Use up to two decimal places.</p>';
        if ($show) {
            $measure = figuretrianglemeasurements($base, [$offset,$height]);
            $instructions .= '<p>Starting area '.round($measure['area'],2).' square units. Starting perimeter '.
                round($measure['perimeter'],2).' units.</p>';
        }
        return $this->diagram($instructions, $start, static function () use ($base, $offset, $height, $step) {
            $divisions = $base === 1 ? 5 : (($base < 5 || $base >= 10) ? 2 : 1);
            $plot = new StemStudioPaperGrid([-$base,2*$base,$step,$divisions,'Offset'],
                [0,2*$base,$step,$divisions,'Height'], 840, 560);
            $a = [0,0]; $b = [$offset,$height]; $c = [$base,0];
            $plot->line($a, $b, true);
            $plot->line($b, $c, true);
            $plot->line($a, $c);
            $plot->marks(['A'=>$a, 'B'=>$b, 'C'=>$c]);
            return $plot;
        });
    }
}

// A fixed-size indexed PNG keeps even a large grid small enough to embed.
// Coordinates use the original scales. Only the printed tick labels thin
// out on dense axes; every grid line and both endpoints remain visible.
final class StemStudioPaperGrid {
    private const FONT = __DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    private $image;
    private int $left, $top, $ink, $white, $axis, $major, $minor;
    private bool $ttf;

    // Axis tuple [minimum, maximum, minor step, minor steps per major, label].
    public function __construct(private array $x, private array $y, private int $width,
        private int $height, private bool $down = false, private ?int $labelStride = null, private int $extension = 0) {
        $this->ttf = function_exists('imagettftext') && is_file(self::FONT);
        $this->left = max(48, $this->span($y)+17, (int)ceil($this->span($x)/2)+10);
        $right = max(26, (int)ceil($this->span($x)/2)+10);
        $this->top = $down ? 86 : 50;
        $this->left+=$extension;
        $this->top+=$extension;
        $this->image = imagecreate($width+$this->left+$right+$extension, $height+$this->top+($down ? 28 : 92)+$extension);
        $this->white = imagecolorallocate($this->image, 255,255,255);
        $this->ink = imagecolorallocate($this->image, 18,43,58);
        $this->axis = imagecolorallocate($this->image, 61,84,98);
        $this->major = imagecolorallocate($this->image, 142,161,170);
        $this->minor = imagecolorallocate($this->image, 193,204,210);
        $this->grid($x, true);
        $this->grid($y, false);
        if ($extension) {
            $cx=$this->left+intdiv($width,2);
            $cy=$this->top+intdiv($height,2);
            imagesetthickness($this->image,3);
            foreach ([-1,1] as $side) {
                $x=$cx+$side*(intdiv($width,2)+$extension);
                $y=$cy+$side*(intdiv($height,2)+$extension);
                foreach ([-7,7] as $arm) {
                    imageline($this->image,$x,$cy,$x-$side*12,$cy+$arm,$this->axis);
                    imageline($this->image,$cx,$y,$cx+$arm,$y-$side*12,$this->axis);
                }
            }
        }
    }

    private function span(array $axis): int {
        $length = 0;
        foreach ($this->ticks($axis) as $tick) $length = max($length, strlen((string)$tick));
        return $length*15;
    }

    private function ticks(array $axis): array {
        $low = (int)round($axis[0]*1000);
        $high = (int)round($axis[1]*1000);
        $step = (int)round($axis[2]*1000);
        $count = intdiv($high-$low,$step);
        return array_map(static fn($i) => ($low+$step*$i)/1000, range(0,$count));
    }

    private function text(string $text, int $cx, int $cy, bool $right = false, bool $badge = false): void {
        $font = 19;
        if ($this->ttf) {
            $box = imagettfbbox($font, 0, self::FONT, $text);
            $width = $box[2]-$box[0];
            $height = $box[1]-$box[7];
        } else {
            $width = imagefontwidth(5)*strlen($text);
            $height = imagefontheight(5);
        }
        $x = $cx-($right ? $width : intdiv($width,2));
        $y = $cy-intdiv($height,2);
        if ($badge) imagefilledrectangle($this->image, $x-2,$y-2,$x+$width+2,$y+$height+2,$this->white);
        if ($this->ttf) imagettftext($this->image, $font, 0, $x-$box[0], $y-$box[7], $this->ink, self::FONT, $text);
        else imagestring($this->image, 5, $x,$y, $text, $this->ink);
    }

    private function grid(array $axis, bool $horizontal): void {
        $ticks = $this->ticks($axis);
        $last = count($ticks)-1;
        $space = $horizontal ? $this->span($axis)+8 : 33;
        $length = $horizontal ? $this->width : $this->height;
        $interval = $axis[3]*max(1,(int)ceil($space*$last/($length*$axis[3])));
        $stride=$this->labelStride;
        if ($stride===1 && $horizontal) {
            // Match the horizontal label thinning of the coordinate-grid
            // renderer at its supported integer aspect ratios.
            $x=$this->x[1];
            $y=$this->y[1];
            if (($x===10 && $y===15) || ($x===11 && $y>=12) || ($x>=12 && !($x>=13 && $y===2))) $stride=2;
        }
        foreach ($ticks as $i => $tick) {
            $edge = $i === 0 || $i === $last;
            $dark = ($edge && !$this->extension) || $tick == 0;
            $color = $dark ? $this->axis : ($i%$axis[3] === 0 ? $this->major : $this->minor);
            $pos = (int)round($length*$i/$last);
            $label = $edge || ($i%$interval === 0 && $last-$i >= $interval);
            // A printed line exercise may number only multiples of a
            // given unit. Leave intermediate squares intact for plotting.
            if ($stride!==null) $label=$stride>0 && ($horizontal || $tick!=0) && (int)$tick%$stride===0;
            imagesetthickness($this->image, $dark ? 3 : 2);
            if ($horizontal) {
                $x = $this->left+$pos;
                imageline($this->image, $x,$this->top-$this->extension, $x,$this->top+$this->height+$this->extension, $color);
                if ($label) $this->text((string)$tick, $x, $this->top+($this->down ? -24 : $this->height+$this->extension+26));
            } else {
                $y = $this->top+($this->down ? $pos : $this->height-$pos);
                imageline($this->image, $this->left-$this->extension,$y, $this->left+$this->width+$this->extension,$y, $color);
                if ($label) $this->text((string)$tick, $this->left-$this->extension-13, $y, true);
            }
        }
        // The accompanying text always carries the exact Unicode axis name.
        // The bundled drawing font supports only a subset of those glyphs.
        $name = preg_match('~^[a-zA-Z0-9 .,+/()_%°-]+$~uD', $axis[4]) ? $axis[4] : ($horizontal ? 'x' : 'y');
        $center = $this->down && !$horizontal ? 34 : $this->left+intdiv($this->width,2);
        $this->text($name, $center, $horizontal && !$this->down ? $this->top+$this->height+$this->extension+67 : 22);
    }

    private function pixel(array $point): array {
        $u = ($point[0]-$this->x[0])/($this->x[1]-$this->x[0]);
        $v = ($point[1]-$this->y[0])/($this->y[1]-$this->y[0]);
        return [$this->left+(int)round($this->width*$u),
            $this->top+(int)round($this->height*($this->down ? $v : 1-$v))];
    }

    public function line(array $a, array $b, bool $dashed = false): void {
        [$x,$y] = $this->pixel($a);
        [$u,$v] = $this->pixel($b);
        imagesetthickness($this->image, $dashed ? 5 : 6);
        if (!$dashed) {
            imageline($this->image, $x,$y,$u,$v,$this->ink);
            return;
        }
        $length = hypot($u-$x,$v-$y);
        for ($t = 0; $t < $length; $t += 22) {
            $f = $t/$length;
            $g = min(1,($t+14)/$length);
            imageline($this->image, (int)round($x+$f*($u-$x)), (int)round($y+$f*($v-$y)),
                (int)round($x+$g*($u-$x)), (int)round($y+$g*($v-$y)), $this->ink);
        }
    }

    public function arrow(array $a, array $b): void {
        [$x,$y] = $this->pixel($a);
        [$u] = $this->pixel($b);
        $center = intdiv($x+$u,2);
        $dx = ($u <=> $x)*13;
        imagefilledpolygon($this->image, [$center+$dx,$y, $center-$dx,$y-11, $center-$dx,$y+11], $this->ink);
    }

    // For interval questions the entire printed line is part of the prompt.
    // Keep the white backing of a label clear of the existing dark ink.
    private function clearBadge(int $cx, int $cy, int $half): bool {
        for ($y = $cy-16; $y <= $cy+16; $y++) {
            for ($x = $cx-$half-4; $x <= $cx+$half+4; $x++) {
                if (imagecolorat($this->image, $x, $y) === $this->ink) return false;
            }
        }
        return true;
    }

    public function marks(array $points, bool $preserveLines = false): void {
        $marks = [];
        foreach ($points as $letter => $point) {
            [$x,$y] = $this->pixel($point);
            $marks[$x.','.$y] ??= [$x,$y,[]];
            $marks[$x.','.$y][2][] = $letter;
        }
        $xGap = $this->width*$this->x[2]/($this->x[1]-$this->x[0]);
        $gap = min($xGap, $this->height*$this->y[2]/($this->y[1]-$this->y[0]));
        $radius = min(9, (int)floor($gap*0.36));
        $occupied = [];
        foreach ($marks as [$x,$y]) {
            imagefilledellipse($this->image, $x,$y, 2*$radius,2*$radius, $this->ink);
            $occupied[] = [$x,$y,$radius,$radius];
        }
        // A crowded cluster must not cover another point or a tick. The
        // printed list above the diagram gives every labelled coordinate.
        foreach ($marks as [$x,$y,$letters]) {
            $label = implode('/', $letters);
            $half = 11*strlen($label);
            $dx = 14+$half;
            $padding = $half;
            $places = [[$dx,-25],[-$dx,-25],[$dx,25],[-$dx,25],[$dx,0],[-$dx,0],[0,25],[0,-25]];
            if ($preserveLines) {
                // Adjacent intervals may be narrower than one letter. Align
                // each badge above/below its dot and stagger crowded pairs.
                if ($xGap < 26) {
                    $padding = 9;
                    $shift = $x === $this->left ? 9 : ($x === $this->left+$this->width ? -9 : 0);
                    array_unshift($places, [$shift,-25], [$shift,25], [$shift,-59], [$shift,59]);
                }
                // A diagonal at a corner may leave only the edge of the grid free.
                foreach ([-1,1] as $sx) foreach ([-1,1] as $sy) {
                    $places[] = [$sx*52,$sy*16];
                    $places[] = [$sx*16,$sy*52];
                }
            }
            foreach ($places as [$u,$v]) {
                $cx = $x+$u;
                $cy = $y+$v;
                if ($cx-$padding < $this->left || $cx+$padding > $this->left+$this->width ||
                    $cy-14 < $this->top || $cy+14 > $this->top+$this->height) continue;
                foreach ($marks as [$px,$py]) {
                    if (($px !== $x || $py !== $y) && hypot($cx-$px,$cy-$py) <= hypot($u,$v)) continue 2;
                }
                foreach ($occupied as [$px,$py,$w,$h]) {
                    if (abs($cx-$px) < $half+$w+2 && abs($cy-$py) < 14+$h+2) continue 2;
                }
                if ($preserveLines && !$this->clearBadge($cx, $cy, $half)) continue;
                $this->text($label, $cx, $cy, false, true);
                $occupied[] = [$cx,$cy,$half,14];
                break;
            }
        }
    }

    public function displayWidth(): int {
        return intdiv(imagesx($this->image),2);
    }

    public function png(): string {
        ob_start();
        try {
            return imagepng($this->image, null, 9) ? ob_get_contents() : '';
        } finally {
            ob_end_clean();
        }
    }
}
