<!DOCTYPE html>
<?php
	$dbsetup = true; //prevents connection to database
	require_once "../init_without_validate.php";
	require_once __DIR__ . '/../includes/branding.php';
?>
<html lang="en">
<head>
<title><?= Sanitize::encodeStringForDisplay($installname) ?> – Entering Answers</title>
<?= siteFaviconLinks($installname, $imasroot, $CFG['GEN'] ?? []) ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="<?php echo $staticroot;?>/myopenstem-theme.css?v=122323r10">
<link rel="stylesheet" href="<?php echo $staticroot;?>/infopages.css?v=121615a" type="text/css">
<style type="text/css">
img {
	vertical-align: middle;
}
</style>
</head>
<body class="stem-answer-guide">
<?php
	$pagetitle = "Entering Answers";
	require_once "../infoheader.php";
?>

<main class="content">
<p>Look for the expected answer format below the question. Use these examples when typing a math answer.</p>
<nav class="stem-answer-sections" aria-label="Answer formats">
    <a href="#numbers">Numbers</a>
    <a href="#fractions">Fractions and mixed numbers</a>
    <a href="#calculations">Calculations</a>
    <a href="#expressions">Algebraic expressions</a>
</nav>

<h2 id="numbers">Numerical Answers</h2>
<p class="ind">
Numerical answers can include whole numbers, negative numbers, and decimals.
</p>
<p class="ind">
In special cases, you may need to enter DNE for "Does not exist", oo for infinity, or -oo for negative infinity.
</p>
<p class="ind">
If your answer is not an exact value, you'll want to enter at least 3 decimal places unless the problem specifies otherwise.
</p>

<h2 id="fractions">Fractions and Mixed Numbers</h2>
<p class="ind">
Some questions ask for fractions or mixed number answers.
</p>
<p class="ind">Enter fractions like 2/3 for <img src="<?php echo "$imasroot/info/answerimgs/23.gif"?>" alt="two thirds">. If not specified, the fraction
does not need to be reduced, so <img src="<?php echo "$imasroot/info/answerimgs/24.gif"?>" alt="two fourths"> is considered the same as <img src="<?php echo "$imasroot/info/answerimgs/12.gif"?>" alt="one half">.</p>
<p class="ind">
For a reduced fraction answer, be sure to reduce your fraction to lowest terms.
If <img src="<?php echo "$imasroot/info/answerimgs/12.gif"?>" alt="one half"> is the correct answer, <img src="<?php echo "$imasroot/info/answerimgs/24.gif"?>" alt="two fourths"> is not reduced, and would be marked wrong.</p>

<p class="ind">For both fraction and reduced fraction type problems, improper
fractions are OK, like <img src="<?php echo "$imasroot/info/answerimgs/103.gif"?>" alt="ten thirds">, but mixed numbers will not be accepted.</p>

<p class="ind">
For a mixed number problem, enter your answer like 5_1/3 for <img src="<?php echo "$imasroot/info/answerimgs/513.gif"?>" alt="five and one third">. Improper
fractions will not be accepted. Also, be sure to reduce the fractional portion of the mixed number to lowest terms.</p>

<h2 id="calculations">Calculations</h2>
<p class="ind">Some questions allow calculations be entered as answers.  You can also enter whole numbers,
negative numbers, or decimal numbers.  If you enter a decimal value, be sure to give <i>at least</i> 3 decimal places.</p>

<table class="bordered">
<caption>Calculation examples</caption>
<tr><th scope="col">Enter</th><th scope="col">Result</th></tr>
<tr><td>sqrt(4)</td><td><img src="<?php echo "$imasroot/info/answerimgs/s4.gif"?>" alt="square root of four"> = 2</td></tr>
<tr><td>2/(5-3)</td><td><img src="<?php echo "$imasroot/info/answerimgs/2o5m3.gif"?>" alt="two divided by the quantity five minus three"> = 1</td></tr>
<tr><td>3^2</td><td><img src="<?php echo "$imasroot/info/answerimgs/3s.gif"?>" alt="three squared"> = 9</td></tr>
<tr><td>sin(pi)</td><td><img src="<?php echo "$imasroot/info/answerimgs/sinpi.gif"?>" alt="sine of pi"> = 0</td></tr>
<tr><td>arctan(1)</td><td><img src="<?php echo "$imasroot/info/answerimgs/arctan1.gif"?>" alt="arctangent of one"> (note: tan^-1(1) will not work)</td></tr>
<tr><td>log(100)</td><td><img src="<?php echo "$imasroot/info/answerimgs/log100.gif"?>" alt="log base ten of one hundred"> = 2</td></tr>
</table>
<p class="ind">Note that when entering functions like sqrt and sin, use parentheses around the input.  sin(3) is ok, but sin3 is not.
</p>
<p class="ind">You can use the Preview button to see how the computer is interpreting what you have entered</p>

<h2 id="expressions">Algebraic Expressions</h2>
<p class="ind">Some questions ask for algebraic expression answers.  With these types of questions,
be sure to use the variables indicated.  In your answer, you can also use mathematical expressions for numerical calculations.</p>

<table class="bordered">
<caption>Algebraic expression examples</caption>
<tr><th scope="col">Enter</th><th scope="col">Result</th></tr>
<tr><td>-3x^2+5</td><td><img src="<?php echo "$imasroot/info/answerimgs/m3xs.gif"?>" alt="negative three times x squared plus five"></td></tr>
<tr><td>(2+x)/(3-x)</td><td><img src="<?php echo "$imasroot/info/answerimgs/2pxo3mx.gif"?>" alt="the quantity two plus x divided by the quantity three minus x"></td></tr>
<tr><td>sqrt(x-5)</td><td><img src="<?php echo "$imasroot/info/answerimgs/sxm5.gif"?>" alt="square root of the quantity x minus five"></td></tr>
<tr><td>3^(x+7)</td><td><img src="<?php echo "$imasroot/info/answerimgs/3txp7.gif"?>" alt="three raised to the power x plus seven"></td></tr>
<tr><td>1/(x(x+1))</td><td><img src="<?php echo "$imasroot/info/answerimgs/1oxtxp1.gif"?>" alt="one divided by the product of x and the quantity x plus one"></td></tr>
<tr><td>5/3x+2/3</td><td><img src="<?php echo "$imasroot/info/answerimgs/53x.gif"?>" alt="five thirds times x plus two thirds"></td></tr>
<tr><td>sin(pi/3x)</td><td><img src="<?php echo "$imasroot/info/answerimgs/sinpio3x.gif"?>" alt="sine of the product of pi over three and x"></td></tr>
<tr><td>ln(x)/ln(7)</td><td><img src="<?php echo "$imasroot/info/answerimgs/lnoln.gif"?>" alt="natural log of x divided by natural log of seven"></td></tr>
<tr><td>arcsin(x)</td><td><img src="<?php echo "$imasroot/info/answerimgs/arcsinx.gif"?>" alt="arcsine of x"></td></tr>
</table>
<p class="ind">
With any function like sqrt, log, or sin, be sure to put parentheses around the input:  sqrt(x+3) is OK, but sqrtx+3 or sqrt x+3 is not.</p>

<p class="ind">Note that the shorthand notation sin^2(x) will display correctly but not evaluate correctly; use (sin(x))^2 instead.</p>

<p class="ind">
Unless the problem gives specific directions, any algebraically equivalent expression is acceptable.
For example, if the answer was <img src="<?php echo "$imasroot/info/answerimgs/f1.gif"?>" alt="the product of x plus two and x plus three">, then <img src="<?php echo "$imasroot/info/answerimgs/f2.gif"?>" alt="the product of x plus three and x plus two"> and <img src="<?php echo "$imasroot/info/answerimgs/f3.gif"?>" alt="the product of three plus x and two plus x"> would also be acceptable.</p>

<p class="ind">
You can use the Preview button to see how the computer is interpreting your answer.  If you see "syntax ok", it means the computer
can understand what you typed (though it may not be the correct answer).  If you see "syntax error", you may be missing a
parenthese or have used the wrong variables in your answer.</p>


</main>

</body>
</html>
