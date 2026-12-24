<?php
// Mathematical evidence only. Read the original student prompt, before
// any conversion which might flatten a subscript or join separate spans.
function stemStudioIntegerExpression(string $prompt): ?int {
    if (strlen($prompt)>512) return null;
    $direction='(?:evaluate(?:\h+each\h+expression)?|calculate)';
    // Markdown emphasis must surround the entire instruction, never the
    // expression. Accept the punctuation inside or outside that pair.
    if (!preg_match('~^(?:'.$direction.'[.:]?|\*\*'.$direction.'(?:[.:]\*\*|\*\*[.:]?))'.
        '(?:\h*\r?\n\h*|\h+)([^\r\n]+)$~iuD',trim($prompt," \t\r\n"),$match)) return null;
    $body=$match[1];
    if (str_contains($body,'\\')) {
        if (!preg_match('~^\\\\\(([^\\\\]+)\\\\\)$~D',$body,$math)) return null;
        $body=$math[1];
        // Inside TeX the caret binds just one unbraced token. Reading
        // 2^12 as 2^{12} could disagree with what the student sees.
        if (preg_match('/\^\h*[0-9]{2}/u',$body)) return null;
    }
    $body=strtr($body,['×'=>'*','·'=>'*','⋅'=>'*']);
    // Keep a spaced U+2212 before a negative numeral distinct from --,
    // mixed signs and + −. Leave the second minus on its own factor so
    // that a power still binds first. Never join adjacent numbers.
    if (preg_match('/\h[⁰¹²³⁴⁵⁶⁷⁸⁹]/u',$body) ||
        !preg_match_all('/[0-9]+|\^\h*(?:[0-9]+|\{[0-9]+\})|[⁰¹²³⁴⁵⁶⁷⁸⁹]+|\h+−\h+(?=−[0-9])|\H/u',$body,$parts) ||
        count($parts[0])>96) return null;
    foreach ($parts[0] as $i=>$token) {
        if (str_contains($token,'−')) $parts[0][$i]=$token==='−'?'-':'subtract-negative';
    }
    return (new StemStudioIntegerParser($parts[0]))->result();
}

// Display copy only. Keep the original prompt for verification and editing.
// The complete parse guarantees that ** can only surround the instruction
// and that any TeX delimiters enclose the entire expression.
function stemStudioIntegerDisplay(string $prompt): string {
    $value=stemStudioIntegerExpression($prompt);
    if ($value===null) return $prompt;
    $text=preg_replace('~\\\\\(\h*|\h*\\\\\)~u','',$prompt);
    $text=strtr($text,['**'=>'','-'=>'−','*'=>'×','·'=>'×','⋅'=>'×']);
    // Attach a multidigit exponent directly to its base. Plain text works
    // in the student player, HTML print and Word without a math renderer.
    $text=preg_replace_callback('/\h*\^\h*(?:\{([0-9]+)\}|([0-9]+))/u',
        static fn(array $m): string => strtr($m[2]??$m[1],[
            '0'=>'⁰','1'=>'¹','2'=>'²','3'=>'³','4'=>'⁴','5'=>'⁵','6'=>'⁶','7'=>'⁷','8'=>'⁸','9'=>'⁹'
        ]),$text);
    // Group the entire signed power, never just the base. Additional
    // parentheses may exceed the original token or nesting limit.
    $grouped=preg_replace('/(−\h+)(−[0-9]+[⁰¹²³⁴⁵⁶⁷⁸⁹]*)/u','$1($2)',$text);
    return $grouped!==$text && stemStudioIntegerExpression($grouped)===$value ? $grouped : $text;
}

// Bounded recursive descent. Each intermediate must be an exact integer
// within the same limits as a literal, even if it later cancels out.
final class StemStudioIntegerParser {
    private const LIMIT=999999999;
    private const SUPERSCRIPTS=['⁰'=>'0','¹'=>'1','²'=>'2','³'=>'3','⁴'=>'4',
        '⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9'];
    private int $index=0,$operations=0;

    public function __construct(private array $tokens) {}

    public function result(): ?int {
        $value=$this->sum(0);
        return $this->index===count($this->tokens) && $this->operations>0 ? $value : null;
    }

    private function peek(): string {
        return $this->tokens[$this->index]??'';
    }

    private function sum(int $depth): ?int {
        if ($depth>12) return null;
        $value=$this->product($depth);
        while ($value!==null && in_array($op=$this->peek(),['+','-','subtract-negative'],true)) {
            ++$this->index;
            if ($op!=='subtract-negative' && in_array($this->peek(),['+','-'],true)) return null;
            if (++$this->operations>32) return null;
            $term=$this->product($depth);
            if ($term===null) return null;
            $value=$op==='+'?$value+$term:$value-$term;
            if (abs($value)>self::LIMIT) return null;
        }
        return $value;
    }

    private static function multiply(int $a,int $b): ?int {
        if ($a!==0 && abs($b)>intdiv(self::LIMIT,abs($a))) return null;
        return $a*$b;
    }

    private function product(int $depth): ?int {
        $value=$this->factor($depth);
        while ($value!==null && in_array($op=$this->peek(),['*','÷'],true)) {
            ++$this->index;
            if (++$this->operations>32) return null;
            $factor=$this->factor($depth);
            if ($factor===null) return null;
            if ($op==='*') $value=self::multiply($value,$factor);
            else {
                if ($factor===0 || $value%$factor!==0) return null;
                $value=intdiv($value,$factor);
            }
        }
        return $value;
    }

    private function factor(int $depth): ?int {
        $sign=$this->peek();
        if ($sign==='-' || $sign==='+') ++$this->index;
        $token=$this->peek();
        ++$this->index;
        if ($token==='(') {
            $base=$this->sum($depth+1);
            if ($base===null || $this->peek()!==')') return null;
            ++$this->index;
        } elseif (preg_match('/^(?:0|[1-9][0-9]{0,8})$/D',$token)) $base=(int)$token;
        else return null;

        $token=$this->peek();
        $digits=strtr($token,self::SUPERSCRIPTS);
        if (preg_match('/^\^\h*(.+)$/uD',$token,$exponent)) $digits=trim($exponent[1],'{}');
        elseif ($digits===$token) $digits=null;
        $value=$base;
        if ($digits!==null) {
            // Consume exactly one exponent on this base. A complete
            // parenthesized subexpression is a new base. An adjacent
            // second exponent remains unconsumed and fails the parse.
            if (++$this->operations>32 ||
                !preg_match('/^(?:0|[1-9][0-9]?)$/D',$digits) || ($base===0 && $digits==='0')) return null;
            ++$this->index;
            $value=1;
            for ($i=(int)$digits;$i>0;--$i) {
                $value=self::multiply($value,$base);
                if ($value===null) return null;
            }
        }
        // Power binds more tightly than the sign outside its base.
        return $sign==='-'?-$value:$value;
    }
}
