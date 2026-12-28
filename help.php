<?php
	$dbsetup = true; //prevents connection to database
	$init_skip_csrfp = true;
	require_once "init_without_validate.php";
	if (!isset($_GET['bare'])) {
		require_once __DIR__ . '/includes/branding.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $installname;?> Help</title>
<?= siteFaviconLinks($installname, $imasroot, $CFG['GEN'] ?? []) ?>
<link rel="stylesheet" href="<?php echo $staticroot;?>/assessment/libs/help.css?v=112426" type="text/css" />
<link rel="stylesheet" href="<?php echo $staticroot;?>/iconfonts/style.css?v=081316" type="text/css" />
<link rel="stylesheet" href="<?php echo $staticroot;?>/tinymce4/skins/lightgray/skin.min.css?v=061416" type="text/css" />
<link rel="stylesheet" media="screen" href="<?php echo $staticroot;?>/myopenstem-theme.css?v=122906">
<link rel="stylesheet" media="screen" href="<?php echo $staticroot;?>/myopenstem-paper.css?v=122908">
<link rel="stylesheet" media="screen" href="<?php echo $staticroot;?>/myopenstem-frame.css?v=122907">
<?php
	}
//IMathAS:  Reads sections of the help.html file
//(c) 2006 David Lippman
	$section = isset($_GET['section']) && is_string($_GET['section']) ? Sanitize::simpleString($_GET['section']) : null;
	if ($section === null && !isset($_GET['bare'])) {
		echo "<style type=\"text/css\">\n";
		echo "div.h2 {margin-left: 10px;} \n div.h3 {margin-left: 20px;} \n div.h4 {margin-left: 30px;} \n div.h5 {margin-left: 40px;} \n";
		echo "</style>\n";
	}
	if (!isset($_GET['bare'])) {
		// this page knows nobody's session, so its header is only the way back
		echo '</head><body class="notfw stem-paper-shell stem-workspace"><div class="mainbody">'
			. '<div class="headerwrapper stem-workspace-bar"><div class="stem-workspace-home">'
			. '<a class="stem-workspace-brand" href="' . $imasroot . '/index.php">' . myOpenStemLogo($installname, $imasroot, 164, '')
			. '<span class="stem-brand-word">' . _('Home') . '</span></a></div></div>'
			. '<div class="midwrapper stem-guide" role="main"><div class="breadcrumb"><a href="' . $imasroot . '/index.php">' . _('Home') . '</a> &gt; '
			. ($section === null ? _('Help') : '<a href="' . $imasroot . '/help.php">' . _('Help') . '</a>') . '</div>';
	}
	// one title on the page: the section asked for, or the help's own, with every heading below it a step down
	$stemHeadings = function ($line, $down) {
		return preg_replace_callback('/<(\/?)h([1-6])\b/', function ($m) use ($down) {
			return '<' . $m[1] . 'h' . max(1, min(6, $m[2] + $down));
		}, $line);
	};
	$stemDown = 0;
	$stemList = ''; // what is under the section asked for: the file has it first, the page has it under the title


	$indiv = false;
	$intoc = false;
	$ndiv = 0;
	$nul = 0;
	$inbody = false;
	$handle = fopen("help.html", "r");
	
	if ($handle) {
		while (!feof($handle)) {
			$buffer = fgets($handle, 4096);
			$buffer = str_replace('https://yourIMathASsite', $basesiteurl, $buffer);
			$buffer = str_replace('IMathAS', $installname, $buffer);
			$buffer = str_replace('@whitelist@', Sanitize::getFileWhitelist(), $buffer);
			if (!$inbody) {
				if (strpos($buffer,"<body")!==false) {
					$inbody = true;
				}
				continue;
			}
			if ($section === null) {
				if (strpos($buffer, '</body') !== false) {
					break; // the end of this page is printed below
				}
				if (strpos($buffer, '<h1 id=') !== false) {
					$stemDown = 1;
				}
				echo $stemHeadings($buffer, $stemDown);
				continue;
			} 
			if ($indiv) {
				$buffer = preg_replace('/<a\s+href\="#([^"]+)"[^>]*>/',"<a href=\"help.php?section=$1\">",$buffer);
				echo $stemHeadings($buffer, $stemDown);
				$ndiv += substr_count($buffer,"<div");
				$ndiv -= substr_count($buffer,"</div");
				if ($ndiv==0) {
					break;
				}
			} else if ($intoc) {
				$stemList .= $buffer;
				$nul += substr_count($buffer,"<ul");
				$nul -= substr_count($buffer,"</ul");
				if ($nul==0) {
					$stemList .= "</ul>\n";
					$intoc = false;
				}
			} else if (strpos($buffer,"<li><a href=\"#{$section}\"")!==false) {
				$next = fgets($handle, 4096);
				if (strpos($next, "<ul>")!==false) {
					$intoc = true;
					$nul = 1;
					$stemList .= "<ul>" . $buffer . $next;
				}
			
			} else if (preg_match('/.*<h([1-6])\s+id="?([^">]+).*/',$buffer,$matches) && $matches[2]==$section) {
				if (!isset($_GET['bare'])) {
					echo "<style>\n";
					for ($i=$matches[1]+1;$i<5;$i++) {
						echo "div.h$i { margin-left: " . 10*Sanitize::onlyFloat($i-$matches[1]) . "px;}\n";
					}
					echo "</style>\n";
				}
					
				$stemDown = 1 - $matches[1];
				echo "<div>\n", $stemHeadings($buffer, $stemDown);
				if ($stemList !== '') {
					echo isset($_GET['bare']) ? $stemList : '<nav aria-label="' . _('On this page') . '">' . $stemList . '</nav>';
				}
				$indiv = true;
				$ndiv = 1;
			}	
		}
		fclose($handle);
	} else {
		echo "No handle";
	}
	if (!isset($_GET['bare'])) {
		echo "</div></div></body></html>\n";
	}
?>


