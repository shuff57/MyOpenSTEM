<?php
// Helpers for the assess2 Item Analysis report (course/gb-itemanalysis2.php).
//
// These read the structure stored in imas_assessment_records.scoreddata
// (see AssessRecord::buildNewAssessVersion, recordTry, and reTotalAssess) and
// never touch the database, so they can be checked without a course:
//   php tests/itemanalysis_firsttry_tests.php

class ItemAnalysisFuncs
{
	/**
	 * Whether the final score awarded on a question is full credit.
	 *
	 * This is the raw score the gradebook uses, before penalties are applied,
	 * so it includes retries, regenerated versions, and manual score overrides.
	 *
	 * @param array $questionData  assess_versions[n]['questions'][i] from scoreddata
	 * @return bool
	 */
	public static function isFinalFullCredit($questionData) {
		$raw = $questionData['rawscore'] ?? null;
		return is_numeric($raw) && $raw >= 1;
	}

	/**
	 * Whether a student earned full credit on their first try of a question.
	 *
	 * The first try is the first recorded try of every scored part on the FIRST
	 * version of the question.  A retry or a later regenerated version never
	 * counts, nor does a manual score override, and a student who regenerated the
	 * question before submitting anything did not complete the first version.
	 * Parts left out of the score (answer weight 0, or a "don't count" raw
	 * score of -1) are ignored, as they are in the scoring itself.
	 *
	 * Call it with the question data from the scored attempt, like the rest of
	 * the Item Analysis; on an assessment with retakes that is not necessarily
	 * the student's first encounter with the question.
	 *
	 * @param array $questionData  assess_versions[n]['questions'][i] from scoreddata
	 * @return bool
	 */
	public static function isFirstTryFullCredit($questionData) {
		if (!is_array($questionData) || !isset($questionData['question_versions'][0]) ||
			!is_array($firstver = $questionData['question_versions'][0]) ||
			empty($firstver['tries']) || !is_array($firstver['tries'])
		) {
			// nothing was ever submitted on the first version
			return false;
		}
		$scoredver = $questionData['scored_version'] ?? 0;
		$firstqid = $firstver['qid'] ?? null;
		$scoredqid = $questionData['question_versions'][$scoredver]['qid'] ?? null;
		if ($firstqid === null || $firstqid != $scoredqid) {
			// A regenerated group question can select a different question.
			return false;
		}
		// answer weights were recorded when the question was scored;
		// treat a version without them as a single-part question, as scoring does
		$answeights = isset($firstver['answeights']) && is_array($firstver['answeights'])
			? $firstver['answeights'] : array(1);

		$hasScoredPart = false;
		foreach ($answeights as $pn => $weight) {
			if ($weight <= 0) {
				continue; // this part doesn't count in the score
			}
			if (!isset($firstver['tries'][$pn][0]) || !is_array($firstver['tries'][$pn][0])) {
				// the first version was left with this part untried
				return false;
			}
			$raw = $firstver['tries'][$pn][0]['raw'] ?? null;
			if (!is_numeric($raw)) {
				return false;
			}
			if ($raw == -1) {
				continue; // "don't count in score" submission: leaves it out, like scoring does
			}
			if ($raw < 1) {
				return false;
			}
			$hasScoredPart = true;
		}
		return $hasScoredPart;
	}

	/**
	 * Whole-number percentage of $num out of $den, for the Item Analysis table.
	 * 'N/A' when $den is not positive, since there is nothing to base it on.
	 *
	 * @param int|float $num
	 * @param int|float $den
	 * @return string
	 */
	public static function pct($num, $den) {
		return ($den > 0) ? round(100 * $num / $den) . '%' : 'N/A';
	}
}
