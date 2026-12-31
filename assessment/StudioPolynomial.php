<?php

require_once __DIR__.'/mathparser.php';
require_once __DIR__.'/interpret5.php';
require_once __DIR__.'/macros/parsers.php';

// Exact single-variable scoring for Studio substitution exercises. Each node
// represents ascending integer coefficients over one positive denominator.
final class StudioPolynomial
{
    private const DEGREE = 6;
    // A convolution sums at most seven products. Even before reduction,
    // 7 * LIMIT^2 fits in a signed 64-bit integer.
    private const LIMIT = 1000000000;

    public static function equivalent(string $given, string $key, string $variable): bool
    {
        if (PHP_INT_SIZE < 8 || !preg_match('/^[a-df-hj-z]$/D', $variable)) return false;
        try {
            $expected = self::parse($key, $variable);
            if ($expected->denominator !== 1 || max($expected->terms) > 999999 ||
                min($expected->terms) < -999999) return false;
            $actual = self::parse($given, $variable);
            return $actual->denominator === 1 && $actual->terms === $expected->terms;
        } catch (InvalidArgumentException $e) {
            return false;
        }
    }

    private static function parse(string $text, string $variable): self
    {
        if (strlen($text) > 512 || preg_match('/[⁰¹²³⁴⁵⁶][0-9.]/u', $text)) {
            throw new InvalidArgumentException();
        }
        $text = strtr($text, [
            '−'=>'-', '–'=>'-', '‒'=>'-', '—'=>'-', '―'=>'-',
            '×'=>'*', '⋅'=>'*', '·'=>'*', '÷'=>'/', '⁄'=>'/', '∕'=>'/',
            '（'=>'(', '）'=>')', '⁰'=>'^0', '¹'=>'^1', '²'=>'^2', '³'=>'^3', '⁴'=>'^4',
            '⁵'=>'^5', '⁶'=>'^6',
        ]);
        // The native parser casts numeric tokens to floats, skips lone dots
        // and supplies implicit multiplication between adjacent numbers. Give
        // it small literal IDs and keep the original base-ten digits here.
        preg_match_all('/[0-9.]+|[^ \t\r\n]/', $text, $matches);
        $literals = [];
        $source = '';
        $groups = 0;
        $operand = false;
        $sign = false;
        foreach ($matches[0] as $token) {
            if (str_contains('0123456789.', $token[0])) {
                if ($operand || !preg_match('/^(?:[0-9]{1,9}(?:\.[0-9]{1,6})?|\.[0-9]{1,6})$/D', $token)) {
                    throw new InvalidArgumentException();
                }
                $digits = explode('.', $token);
                $literals[] = new self([(int)implode('', $digits)], 10 ** strlen($digits[1] ?? ''));
                $token = (string)count($literals);
                $operand = true;
            } elseif ($token === $variable) {
                $operand = true;
            } elseif ($token === '(') {
                if (++$groups > 24) throw new InvalidArgumentException();
                $operand = false;
            } elseif ($token === ')') {
                if (!$operand || --$groups < 0) throw new InvalidArgumentException();
            } elseif ($operand && str_contains('+-*/^', $token)) {
                $operand = false;
            } elseif (!$operand && !$sign && ($token === '-' || ($token === '+' && ($source === '' || str_ends_with($source, '('))))) {
                $source .= $token;
                $sign = true;
                continue;
            } else {
                throw new InvalidArgumentException();
            }
            $source .= $token;
            $sign = false;
        }
        if (!$operand || $groups !== 0) throw new InvalidArgumentException();
        $parser = parseMathQuiet(numfuncPrepForEval($source, [$variable]), $variable, [], '', true);
        if (!$parser || empty($parser->AST)) throw new InvalidArgumentException();
        $size = 0;
        return self::read($parser->AST, $literals, $size, 1);
    }

    private static function read(array $node, array $literals, int &$size, int $depth): self
    {
        if (++$size > 127 || $depth > 32) throw new InvalidArgumentException();
        if ($node['type'] === 'number') {
            return $literals[(int)$node['symbol'] - 1] ?? throw new InvalidArgumentException();
        }
        if ($node['type'] === 'variable') return new self([0, 1], 1, true);
        if ($node['type'] !== 'operator') throw new InvalidArgumentException();
        $left = self::read($node['left'], $literals, $size, $depth + 1);
        $op = $node['symbol'];
        if ($op === '~') return $left->multiply(new self([-1]));
        $right = self::read($node['right'], $literals, $size, $depth + 1);
        if ($op === '+' || $op === '-') {
            $sum = [];
            $n = max(count($left->terms), count($right->terms));
            for ($i = 0; $i < $n; ++$i) {
                $a = ($left->terms[$i] ?? 0) * $right->denominator;
                $b = ($right->terms[$i] ?? 0) * $left->denominator;
                $sum[] = $op === '+' ? $a + $b : $a - $b;
            }
            return new self($sum, $left->denominator * $right->denominator, $left->usesVariable || $right->usesVariable);
        }
        if ($op === '*') return $left->multiply($right);
        if ($op === '/' && !$right->usesVariable && $right->terms[0] !== 0) {
            return $left->multiply(new self([$right->denominator], $right->terms[0]));
        }
        if ($op === '^' && $node['right']['type'] === 'number' && $right->denominator === 1) {
            $power = $right->terms[0];
            if ($power > self::DEGREE || ($power === 0 && ($left->usesVariable || !$left->terms[0]))) {
                throw new InvalidArgumentException();
            }
            $product = new self([1]);
            for ($i = 0; $i < $power; ++$i) $product = $product->multiply($left);
            return $product;
        }
        throw new InvalidArgumentException();
    }

    private function multiply(self $factor): self
    {
        $degree = count($this->terms) + count($factor->terms) - 2;
        if ($degree > self::DEGREE) throw new InvalidArgumentException();
        $product = array_fill(0, $degree + 1, 0);
        foreach ($this->terms as $i => $a) {
            foreach ($factor->terms as $j => $b) $product[$i + $j] += $a * $b;
        }
        return new self($product, $this->denominator * $factor->denominator, $this->usesVariable || $factor->usesVariable);
    }

    private function __construct(private array $terms, private int $denominator = 1, private bool $usesVariable = false)
    {
        // Keep the variable flag through cancellations so (x-x+1) cannot
        // serve as a constant denominator. Only reduce the coefficients.
        while (count($terms) > 1 && end($terms) === 0) array_pop($terms);
        $divisor = abs($denominator);
        foreach ($terms as $term) {
            $other = abs($term);
            while ($other) [$divisor, $other] = [$other, $divisor % $other];
            if ($divisor === 1) break;
        }
        if ($denominator < 0) $divisor = -$divisor;
        $this->denominator = intdiv($denominator, $divisor);
        if ($this->denominator > self::LIMIT) throw new InvalidArgumentException();
        foreach ($terms as $i => $term) {
            $terms[$i] = intdiv($term, $divisor);
            if (abs($terms[$i]) > self::LIMIT) throw new InvalidArgumentException();
        }
        $this->terms = $terms;
    }
}
