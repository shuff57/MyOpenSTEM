<?php
// Native student prompts only. Rebuild a small, visible drawing from scratch.
// The browser paints it once. Neither SVG nor a temporary image reference
// belongs to a worksheet, a file import, a teacher key or a saved project.
final class StemWorksheetDrawing {
    private const NUMBER = '(?:0|[1-9][0-9]{0,3})(?:\.[0-9]{1,16})?';
    private const GEOMETRY = [
        'svg' => [], 'g' => [], 'path' => ['d'], 'polyline' => ['points'],
        'rect' => ['x', 'y', 'width', 'height', 'rx'],
        'line' => ['x1', 'x2', 'y1', 'y2'], 'text' => ['x', 'y'],
        'circle' => ['cx', 'cy', 'r'], 'ellipse' => ['cx', 'cy', 'rx', 'ry'],
    ];
    private DOMDocument $output;
    private int $count = 0;
    private array $labelBands = [];
    private bool $ink = false;
    private bool $checkLabels = false;
    private bool $plainLabels = true;

    private function __construct(private int $width, private int $height) {
        $this->output = new DOMDocument('1.0', 'UTF-8');
    }

    // One standalone prompt illustration. Pictures in option groups, answer
    // controls, tables and interactive drawings keep the ordinary paper hold.
    public static function prepare(DOMXPath $xp, string $html): ?array {
        // The HTML parser repairs broken tags and duplicate attributes.
        // Require one well-formed fragment before using that parsed tree.
        $start = strpos($html, '<svg ');
        $end = strpos($html, '</svg>');
        if ($start === false || $end === false || $start >= $end || $end - $start > 65530 ||
            substr_count($html, '<svg') !== 1 || substr_count($html, '</svg>') !== 1) return null;
        $fragment = substr($html, $start, $end - $start + 6);
        $xml = new DOMDocument();
        if (str_contains($fragment, '<!') || str_contains($fragment, '<?') ||
            !$xml->loadXML($fragment, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) ||
            !$xml->documentElement->hasAttribute('viewBox')) return null;
        $roots = $xp->query('//svg');
        if ($roots->length !== 1 || $xp->query('//img | //embed | //object | //canvas | //script | //style | //math')->length) return null;
        $root = $roots->item(0);
        if ($root->getAttribute('role') !== 'img' ||
            $xp->query('ancestor::*[not(self::html or self::body or self::p or self::div or self::figure or self::span)]', $root)->length ||
            !preg_match('/^0 0 ([1-9]\d{1,3}) ([1-9]\d{1,3})$/D', $root->getAttribute('viewbox'), $size)) return null;
        // The detached picture cannot inherit color, typography, clipping
        // or visibility from a question. Accept only known containers and
        // ordinary spacing around the drawing.
        foreach ($xp->query('ancestor::*', $root) as $parent) {
            foreach ($parent->attributes as $attr) {
                if (in_array($attr->name, ['class', 'role', 'aria-label'], true)) continue;
                if ($attr->name === 'style' && preg_match('/^margin:(?:\d+(?:\.\d+)?em)(?: 0)?;?$/D', $attr->value)) continue;
                return null;
            }
            if (!$parent->hasAttribute('class') && !$parent->hasAttribute('role')) continue;
            if ($parent->tagName !== 'div') return null;
            if ($parent->getAttribute('class') === 'stem-responses' && !$parent->hasAttribute('role')) continue;
            if ($parent->getAttribute('role') === 'region' && preg_match('/^question qscope[0-9]+$/D', $parent->getAttribute('class'))) continue;
            return null;
        }
        $w = (int)$size[1];
        $h = (int)$size[2];
        if (min($w, $h) < 32 || max($w, $h) > 1024 || strlen($root->ownerDocument->saveHTML($root)) > 65536) return null;
        if ($root->hasAttribute('height')) {
            $width = $root->getAttribute('width');
            $height = $root->getAttribute('height');
            if (!is_numeric($width) || !is_numeric($height) || $width * $h != $height * $w) return null;
        }
        $builder = new self($w, $h);
        $clean = $builder->copy($root, 0, '#000');
        if (!$clean || !$builder->ink) return null;
        $clean->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        $clean->setAttribute('viewBox', $size[0]);
        $clean->setAttribute('width', (string)$w);
        $clean->setAttribute('height', (string)$h);
        if (!$clean->hasAttribute('font-family')) $clean->setAttribute('font-family', 'sans-serif');
        $svg = $builder->output->saveXML($clean);
        $token = '#stem-worksheet-figure-' . hash('sha256', $svg);
        $image = $root->ownerDocument->createElement('img');
        $image->setAttribute('src', $token);
        $root->parentNode->replaceChild($image, $root);
        // Older clients may paint an ordinary SVG without a label check.
        // Use a distinct field which only the new checker can consume.
        if ($builder->checkLabels) {
            if (!$builder->plainLabels || count($builder->labelBands) > 12 || $w * $h > 160000) return null;
            return ['pointPlot' => $svg, 'token' => $token];
        }
        return ['svg' => $svg, 'token' => $token];
    }

    private function number(string $s, int $max, float $min = 0): bool {
        return preg_match('/^' . self::NUMBER . '$/D', $s) && (float)$s >= $min && (float)$s <= $max;
    }

    // Absolute lines only. Consume every byte, including the arity and
    // separator of each command. Never pass a partially parsed path through.
    private function path(string $s, bool $polyline): bool {
        if (strlen($s) > 8192) return false;
        $number = self::NUMBER;
        $pair = "($number)(?:\s*,\s*|\s+)($number)";
        $at = $segments = 0;
        $s = trim($s);
        while ($at < strlen($s)) {
            if (++$segments > 256) return false;
            if ($polyline) {
                if (!preg_match("~\G$pair(?:\s+|$)~D", $s, $m, 0, $at) ||
                    $m[1] > $this->width || $m[2] > $this->height) return false;
            } else {
                if ($segments === 1 && $s[0] !== 'M') return false;
                if (!preg_match("~\G(?:(?:M|L)\s*$pair|H\s*($number)|V\s*($number)|Z)\s*~", $s, $m, 0, $at) ||
                    ($m[1] ?? 0) > $this->width || ($m[2] ?? 0) > $this->height ||
                    ($m[3] ?? 0) > $this->width || ($m[4] ?? 0) > $this->height) return false;
            }
            $at += strlen($m[0]);
        }
        return $segments >= 2;
    }

    private function copy(DOMElement $node, int $depth, string $fill, float $fontSize = 0,
        float $strokeWidth = 1, string $stroke = 'none', string $anchor = 'start'): ?DOMElement {
        $tag = $node->tagName;
        if ($depth > 8 || ++$this->count > 256 || !isset(self::GEOMETRY[$tag]) ||
            ($depth > 0 && $tag === 'svg')) return null;
        $out = $this->output->createElement($tag);
        $geometry = self::GEOMETRY[$tag];
        foreach ($node->attributes as $attr) {
            $k = $attr->name;
            $v = $attr->value;
            if ($tag === 'svg') {
                // Drop source accessibility metadata. Only a description
                // entered for the new picture may appear on a student copy.
                if (in_array($k, ['role', 'viewbox', 'aria-label'], true)) continue;
                if ($k === 'xmlns' && $v === 'http://www.w3.org/2000/svg') continue;
                if ($k === 'width' && $v === '100%') continue;
                if (in_array($k, ['width', 'height'], true) && $this->number($v, 2048, 32)) continue;
                if ($k === 'style' && preg_match('~^(?:(?:display:block|width:100%|height:auto|background:#fff|max-width:(?:100%|[1-9]\d{1,2}(?:px|em|rem))|margin:(?:\.\d+em\s+)?auto)(?:;|$))+$~D', $v)) continue;
            }
            if (in_array($k, $geometry, true)) {
                $ok = match ($k) {
                    'd', 'points' => $this->path($v, $k === 'points'),
                    'x', 'x1', 'x2', 'cx' => $this->number($v, $this->width),
                    'y', 'y1', 'y2', 'cy' => $this->number($v, $this->height),
                    'rx', 'width' => $this->number($v, $this->width, 0.5),
                    'ry', 'height' => $this->number($v, $this->height, 0.5),
                    'r' => $this->number($v, min($this->width, $this->height), 0.5),
                };
            } else {
                $ok = match ($k) {
                    'fill', 'stroke' => preg_match('/^(?:#[0-9A-Fa-f]{6}|#[0-9A-Fa-f]{3}|black|white|currentColor|none)$/D', $v),
                    'stroke-width' => $this->number($v, 12, 0.5),
                    'stroke-linecap', 'stroke-linejoin' => $v === 'round',
                    'stroke-dasharray' => preg_match('/^[1-9]\d? [1-9]\d?$/D', $v),
                    'font-size' => $this->number($v, 64, 10),
                    'text-anchor' => in_array($v, ['start', 'middle', 'end'], true),
                    'font-family' => in_array($v, ['sans-serif', 'Georgia,serif', 'serif'], true),
                    'font-weight' => in_array($v, ['bold', 'normal', '700'], true),
                    default => false,
                };
            }
            if (!$ok) return null;
            $out->setAttribute($k, $v);
            if ($k === 'fill') $fill = $v;
            if ($k === 'stroke') $stroke = $v;
            if ($k === 'text-anchor') $anchor = $v;
            if ($k === 'font-size') $fontSize = (float)$v;
            if ($k === 'stroke-width') $strokeWidth = (float)$v;
        }
        foreach ($geometry as $k) {
            if ($tag === 'rect' && in_array($k, ['rx', 'x', 'y'], true)) continue;
            if (!$out->hasAttribute($k)) return null;
        }
        if ($tag === 'circle' || $tag === 'ellipse') {
            foreach (['x' => $this->width, 'y' => $this->height] as $axis => $limit) {
                $center = (float)$out->getAttribute('c' . $axis);
                $radius = (float)$out->getAttribute($tag === 'circle' ? 'r' : 'r' . $axis);
                if ($center - $radius < 0 || $center + $radius > $limit) return null;
            }
        }
        if ($tag === 'rect' && ((float)$out->getAttribute('x') + (float)$out->getAttribute('width') > $this->width ||
            (float)$out->getAttribute('y') + (float)$out->getAttribute('height') > $this->height)) return null;
        // Check inherited paint here. The browser also checks the final
        // pixels because later shapes can completely cover earlier ones.
        if ($geometry && !$this->ink) {
            $blank = ['none', 'white', '#fff', '#ffffff'];
            $this->ink = !in_array(strtolower($stroke), $blank, true) ||
                ($tag !== 'line' && !in_array(strtolower($fill), $blank, true));
        }
        if ($this->labelBands && !in_array($tag, ['g', 'text'], true)) {
            // No opaque paint over earlier labels. Allow thin grid lines,
            // unfilled outlines and point markers clear of the text.
            if ($strokeWidth > 4) return null;
            if ($tag === 'circle') {
                $cx = (float)$out->getAttribute('cx');
                $cy = (float)$out->getAttribute('cy');
                $extent = (float)$out->getAttribute('r') + $strokeWidth;
                foreach ($this->labelBands as [$top, $bottom, $right, $baseline, $size]) {
                    if ($cy + $extent < $top || $cy - $extent > $bottom) continue;
                    // Only small points past a numeric tick or well below
                    // a plain label can proceed to the browser's ink check.
                    if ($extent > $size / 2 || ($cx - $extent <= $right && $cy - $extent <= $baseline)) return null;
                    $this->checkLabels = true;
                }
            } elseif ($fill !== 'none' && $tag !== 'line') {
                // A single horizontal or vertical segment encloses no area.
                if ($tag !== 'path' || !preg_match('/^M[0-9., ]+[HV][0-9.]+$/D', $out->getAttribute('d'))) return null;
            }
        }
        if ($tag === 'text') {
            // Keep labels that are visibly dark on white. Treat unknown
            // contrasts, concealed labels and nested text as unsupported.
            $y = (float)$out->getAttribute('y');
            if (!$fontSize || $y == 0) return null;
            if (!in_array($fill, ['currentColor', 'black'], true) &&
                !preg_match('/^#(?:[0-9a-b][0-9a-f]){3}$|^#[0-9a-b]{3}$/iD', $fill)) return null;
            if ($node->childNodes->length !== 1 || $node->firstChild->nodeType !== XML_TEXT_NODE ||
                !preg_match('/^[\pL\pN .,\'?!()+−×÷=\/%°:-]{1,120}$/uD', $node->textContent) || trim($node->textContent) === '') return null;
            // An end-anchored number extends left, independently of its
            // width. Keep the full band for strokes and other scripts.
            $plain = $stroke === 'none' && preg_match('/^[a-zA-Z0-9 .,()°%+−\/-]+$/uD', $node->textContent);
            if (!$plain || $fontSize > 24 || mb_strlen($node->textContent) > 24) $this->plainLabels = false;
            $tick = $plain && $anchor === 'end' && preg_match('/^[−-]?[0-9]+(?:\.[0-9]+)?$/uD', $node->textContent);
            $right = $tick ? (float)$out->getAttribute('x') + 0.2 * $fontSize : INF;
            $low = $plain ? $y + 0.65 * $fontSize : INF;
            $this->labelBands[] = [$y - 2 * $fontSize, $y + $fontSize, $right, $low, $fontSize];
            $out->appendChild($this->output->createTextNode($node->textContent));
        } else {
            foreach ($node->childNodes as $child) {
                if ($child->nodeType === XML_TEXT_NODE && trim($child->nodeValue) === '') continue;
                if (!in_array($tag, ['g', 'svg'], true) || !($child instanceof DOMElement)) return null;
                $element = $this->copy($child, $depth + 1, $fill, $fontSize, $strokeWidth, $stroke, $anchor);
                if (!$element) return null;
                $out->appendChild($element);
            }
        }
        return $out;
    }
}
