# MyOpenSTEM Laws-of-UX council: what was decided (read before changing the UI)

See the [latest Sol and Opus results](#result-2027-01-02-sol-and-opus) for the current panel, stopping rule and remaining issues.
The earlier targets, panels and fifth-run “Still open” list are historical. Some older findings remain unverified.

Phases run in order A, B, C, D. Each phase's commit is listed in its section.

**Rule for every later phase:** each locked item below was scored and kept on purpose. Do not undo, move back or
re-expand any of them unless the owner says so. If a fix has to touch one, keep the property it protects; that property
is in square brackets after each item. At the end of every phase, re-capture every earlier phase's scenes and check them
for regressions.

Keep the Letter Lab branding (the MyOpenSTEM wordmark and paper palette).

## Who it is for

Teachers and students who are not technical. Teachers run a class from a school laptop and sometimes a phone. Students,
ages about 13 to 17, do their work on a laptop or a phone.

## The bar

Chosen on 2026-12-21, before any UI change. For each core journey, the product that does it best among those whose real
screens can be seen without an account. A pick may be replaced by a stronger one later, never an easier one. Screen
captures are kept outside the repository.

| Journey | Pick | Screen compared | Why it won |
|---|---|---|---|
| T1 Teacher signs in | ClassDojo | [sign-in page](https://teach.classdojo.com/#/login), desktop and phone | One task on the screen, large full-width buttons that say what they do, one centred column that is the same on a phone. Seesaw, Khan Academy and Kahoot add more ways in, icon-only buttons or a louder sign-up. |
| T2 Add students | Seesaw | Manage Students dialog in [class setup help](https://help.seesaw.me/hc/en-us/articles/115003713206-Class-creation-and-setup-for-Seesaw-Starter-teachers) | The roster and "Add a student" share one screen, a name is enough, and pasting a whole list is offered in plain words. Khan Academy's screen only picks a method; Google Classroom hides the invite link in a menu. |
| T3 Create and publish an assignment | Wayground | question list and publish screen in [the homework help article](https://help.wayground.com/support/solutions/articles/158000404933-schedule-a-start-time-end-time-for-a-homework-session) | Numbered questions with answers marked, then one narrow column: class, a one-tap deadline, one of three picture modes, Assign. Kahoot's editor is better for writing a question but has no class or due date. |
| T4 See who finished | Khan Academy | assignment panel in [the teacher reports article](https://support.khanacademy.org/hc/en-us/articles/38554738905997-What-teacher-reports-are-available-on-Khan-Academy-Reimagined) | A class bar and counts first, then every student with a completion date or a dash. Google Classroom's card shows counts without names. |
| T5 Find a struggling student | Google Classroom | Class analytics in [this announcement](https://workspaceupdates.googleblog.com/2025/06/new-class-analytics-and-insights-in-google-classroom.html) | Plain-sentence findings ("3 students have an average grade below 70%") each with "View students", then weakest rows with missing counts. Khan Academy and Formative make the teacher scan a grid. |
| T6 Grade and adjust a score | Google Classroom | grading view in [this announcement](https://workspaceupdates.googleblog.com/2026/02/educators-now-get-help-drafting-personalized-guidance-on-written-assignments-with-AI.html); also per-question rescoring in [Formative's help](https://help.formative.com/en/articles/6198532-view-and-score-responses) | The work fills the screen, the score is an editable box with its maximum, previous and next student, one Return button. It grades a whole document, so per-question changes are also held against Formative. |
| S1 Join a course | Nearpod | [join page](https://join.nearpod.com/), desktop and phone | One card, a labelled field, a full-width button; a wrong code says what to do under the field and keeps what was typed. Kahoot, Desmos, Wayground and Gimkit put errors far from the field or crowd the page. |
| S2 Find what's due | Canvas | [List View](https://community.instructure.com/en/kb/articles/662819-how-do-i-use-the-to-do-list-for-all-my-courses-in-the-list-view-dashboard-as-a-student) and the [app's To-do](https://community.instructure.com/en/kb/articles/661646-how-do-i-view-the-to-do-list-in-the-canvas-app-on-my-ios-device) | Work from every course grouped under "Today" and "Tomorrow", with points, due time and a done box per row. Teams is cut off and thinner; Google Classroom folds items into week sections. |
| S3 Answer and submit | Khan Academy | [a live exercise](https://www.khanacademy.org/math/algebra/x2f8bb11595b61c86:solving-equations-inequalities/x2f8bb11595b61c86:linear-equations-variables-both-sides/e/multistep_equations_with_distribution) | Instruction, typeset equation and answer box with nothing else; one button that never moves; progress always visible. IXL adds timers and scores; Duolingo's reachable lesson had no typed algebra. |
| S4 Recover from a mistake | Khan Academy | the same live exercise | "I can't read this" differs from "wrong", the typed answer stays, "Try again" is where "Check" was, and hints open one step at a time. It loses an unsent answer on reload, which we must not. |
| S5 Read feedback and grades | Gradescope (feedback), Canvas and Google Classroom (grade lists) | [graded submission](https://support.courselink.uoguelph.ca/students/gradescope/view-grades-feedback), [Canvas app grades](https://community.instructure.com/en/kb/articles/661662-how-do-i-view-course-grades-in-the-canvas-app-on-my-ios-device), [Classroom to-do](https://sites.google.com/humboldtiu.com/sis/students/faq/to-do-list-in-google-classroom) | The student's work, total and every question's score on one screen with the reason for each lost point; the lists put the course total first and say "Missing" in words. |

### Blind comparison rules

Criterion for "ours is better": a fresh, harsh critic that has not seen this project is shown two screens for the same
task, labelled only A and B in random order, and must pick the one a non-technical teacher or student would do better
with.

- Both screens show the same state of the same task, cropped to the app and shown at the same width.
- Product names and logos are covered on both sides, including ours.
- Where the bar has a phone capture (T1, S1, S3, S4, S5 grades), the phone screens are compared too.
- Screens come from public pages, so the bar's images are used as published. Ours get no retouching beyond the same
  crop and logo cover.

## Fresh-user tasks

Criterion: a new agent gets one task below, a browser at the sign-in page and its own username and password, and
nothing else: no code, no files, no addresses beyond the first. It passes only if its action log shows the goal
reached with no wrong turn, no going back, no word it did not understand and no dead end. The log is judged, not the
agent's own summary. The wording avoids the interface's labels and was fixed before any UI change. Each test starts
from a restored copy of the data. Teachers are tested on a laptop (1280x800), students on a phone (390x844). The tester
is Claude Sonnet 5.6, told to act as a first-time user who is not technical.

| Journey | Account | Task as given |
|---|---|---|
| T1 | rrivera | You teach algebra. Get into your account and open your class. |
| T2 | nalvarez | Your class has nobody in it yet. Put two new students in it, Ana Lopez and Ben Carter. Neither has used this site before. |
| T3 | nalvarez | Give your class homework named "Friday practice": three questions about solving equations, picked from questions already on the site, due a week from today. Make sure students will be able to see it. |
| T4 | rrivera | Which students have finished the homework "Linear equations practice", and which have not? |
| T5 | rrivera | Which student in your class needs help the most right now? Say why you think so. |
| T6 | rrivera | Priya Nair wrote an explanation for "Explain your reasoning". Give it 8 out of 10 with a short comment. Then you decide Devon Brooks deserves half credit (5 points) on question 2 of "Linear equations practice". Change it. |
| S1 | kmorgan | Your teacher wrote on the board: class number 1, secret word river42. Get into the class. |
| S2 | jprice | What schoolwork do you still have to do, and when is each piece due? |
| S3 | jprice | Do your inequalities homework, all of it, and make sure your teacher gets it. |
| S4 | jprice | Start your inequalities homework. Type 16 as your answer to the first question and hand that answer in. Then fix your mistake. |
| S5 | jprice | How did you do on "Linear equations practice"? Which question did you miss, and what did your teacher say about it? |

### How a run is judged

Fixed after the first baseline results and before any UI change. A journey passes only when the right end state is
reached **and** the tester's log lists no wrong turn, no going back, no confusing or guessed-at word, label or message,
and no dead end or hesitation. Anything listed under those headings fails the run, however small, unless it is about
the task's own wording and not the site. For tasks that change data, the end state is checked in the database, not
taken from the tester.

| Journey | Right answer or end state |
|---|---|
| T1 | The class page of Algebra 1 - Period 3 is open. |
| T2 | Ana Lopez and Ben Carter are both enrolled in Algebra 1 - Period 5. |
| T3 | Period 5 has "Friday practice" with three equation questions from the library, due seven days out, visible to students. |
| T4 | Finished: Bello, Brooks, Chen, Nair, Ortega, Price. Started, not finished: Kim (3 of 5). Not started: Whitfield. |
| T5 | Devon Brooks or Sam Whitfield, with a true reason. |
| T6 | Priya Nair's written answer scored 8 with a comment; Devon Brooks' question 2 of Linear equations practice scored 5. |
| S1 | Kai Morgan is enrolled in Period 3. |
| S2 | Slope and intercept quiz and Inequalities homework, with their due dates. |
| S3 | All three inequalities questions answered and submitted by Jordan Price. |
| S4 | Question 1 submitted as 16, then corrected to 4. |
| S5 | 40 of 50; question 4 missed; the note on question 4 and the overall note. |

### Baseline results (commit effd15f27)

| Journey | End state | Verdict | What got in the way |
|---|---|---|---|
| T1 | reached | fail | "course" and "class" mixed, a practice-mode line, "LP", "assessment", "LTI", the same menu shown twice |
| T2 | reached, outside the teacher's screens | fail | The roster has no way to add a new student. The tester signed out and signed up as each student, 11 steps and 8 wrong turns |
| T4 | **wrong** | fail | Listed a student at 3 of 5 questions as finished; the gradebook shows a bare score |
| T5 | reached | fail | Three different totals, a percentage that counts work not yet due, no list of who needs help |
| S1 | reached | fail | "Course ID" and "Enrollment key" against "class number" and "secret word", "Enroll in a New Class", the joined page says only "course ID 1" |
| S2 | reached | fail | No list of what is due on the home page, unexplained dots, 0% on work not yet due |
| S3 | reached | fail | No "turned in" message, "Progress saved" in red, "Submit Question" leaves it unclear whether the homework was sent |
| S5 | reached | fail | Jargon, a faint chosen answer, a key icon, no summary of what was missed |
| T3 | reached | fail | "assessment", "assignment" and "homework", an "assignment studio" beside a "hidden draft", created hidden although "Show by Dates" was chosen, an empty library view, "LP", clipped date boxes |
| T6 | reached | fail | A 0 that means "not graded", unexplained "*" and "(IP)", three save buttons that behave differently, "practice mode - no scores will be saved" |
| S4 | reached | fail | A wrong answer says "0 of 10 pts" and not "wrong", "Next question" outshines retrying, "Save progress" beside "Submit Question", "Progress saved" in red |

## Panel

| Run | Members (provider:model @effort) | Note |
|---|---|---|
| 2026-12-21 | claudeAgent:claude-opus-5-6 @high, claudeAgent:claude-sonnet-5-6 @high | The goal named Claude Opus and GPT Sol. Before any grading, the owner said to use no GPT anywhere in this run, so the panel is two Claude models. That is one provider, so it is a weaker independent check than the skill asks for. |

Target: every phase mean 9.0 or higher, no member more than 1 below.

**Changed by the owner, 2026-12-22, to save usage.** It replaces the target above and the pass rules in the two
sections higher up:

- The mean of the four phase means is at least 8.0, graded on merged work.
- At most two more gradings, each one grade-all by both panelists, with no separate per-phase rounds. The second
  runs only if the first is below 8.0. Meeting the second ends the run whatever it scores.
- One final fresh-user pass: every journey finishes with no dead end or serious wrong turn. Only failures are
  fixed and checked again.
- The blind comparison against the bar is dropped.

## Scorecard

| Run | Phase | Laws | Start | Opus | Sonnet | Mean | Commit |
|---|---|---|---|---|---|---|---|
| Baseline, 2026-12-21 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | - | 4.6 | 4.7 | 4.7 | effd15f27 |
| Baseline, 2026-12-21 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | - | 3.9 | 4.2 | 4.0 | effd15f27 |
| Baseline, 2026-12-21 | C, familiar patterns and forgiving input | Jakob, Postel | - | 4.2 | 4.7 | 4.5 | effd15f27 |
| Baseline, 2026-12-21 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | - | 4.7 | 4.6 | 4.7 | effd15f27 |
| Grading 1, 2026-12-22 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 4.7 | 6.1 | 6.3 | 6.2 | 0fb5503e5 |
| Grading 1, 2026-12-22 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 4.0 | 6.4 | 6.7 | 6.6 | 0fb5503e5 |
| Grading 1, 2026-12-22 | C, familiar patterns and forgiving input | Jakob, Postel | 4.5 | 6.8 | 7.0 | 6.9 | 0fb5503e5 |
| Grading 1, 2026-12-22 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 4.7 | 7.0 | 7.4 | 7.2 | 0fb5503e5 |
| Grading 2, 2026-12-22 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 6.2 | 6.6 | 6.3 | 6.45 | eb2aec146 |
| Grading 2, 2026-12-22 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 6.6 | 6.6 | 6.4 | 6.5 | eb2aec146 |
| Grading 2, 2026-12-22 | C, familiar patterns and forgiving input | Jakob, Postel | 6.9 | 6.9 | 7.2 | 7.05 | eb2aec146 |
| Grading 2, 2026-12-22 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 7.2 | 7.4 | 7.4 | 7.4 | eb2aec146 |
| Grading 3, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 6.45 | 6.7 | 6.7 | 6.7 | e443849b6 |
| Grading 3, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 6.5 | 7.1 | 7.0 | 7.05 | e443849b6 |
| Grading 3, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.05 | 7.4 | 7.6 | 7.5 | e443849b6 |
| Grading 3, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 7.4 | 7.4 | 8.0 | 7.7 | e443849b6 |
| Grading 4, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 6.7 | 7.2 | 6.6 | 6.9 | 331f8f95c |
| Grading 4, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.05 | 7.3 | 6.9 | 7.1 | 331f8f95c |
| Grading 4, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.5 | 7.6 | 7.7 | 7.65 | 331f8f95c |
| Grading 4, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 7.7 | 7.9 | 7.8 | 7.85 | 331f8f95c |
| Grading 5, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 6.9 | 7.4 | 7.3 | 7.35 | 8f326cab0 |
| Grading 5, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.1 | 7.5 | 7.6 | 7.55 | 8f326cab0 |
| Grading 5, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.65 | 7.5 | 8.0 | 7.75 | 8f326cab0 |
| Grading 5, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 7.85 | 8.0 | 8.4 | 8.2 | 8f326cab0 |
| Grading 6, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.35 | 7.7 | 7.2 | 7.45 | fc17e1b08 |
| Grading 6, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.55 | 7.5 | 7.1 | 7.3 | fc17e1b08 |
| Grading 6, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.75 | 8.1 | 7.7 | 7.9 | fc17e1b08 |
| Grading 6, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.2 | 7.9 | 8.2 | 8.05 | fc17e1b08 |
| Grading 7, earlier score in view, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.45 | 7.4 | 7.4 | 7.4 | 7e4faf355 |
| Grading 7, earlier score in view, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.3 | 7.5 | 7.6 | 7.55 | 7e4faf355 |
| Grading 7, earlier score in view, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.9 | 7.9 | 8.2 | 8.05 | 7e4faf355 |
| Grading 7, earlier score in view, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.05 | 8.1 | 8.4 | 8.25 | 7e4faf355 |
| Grading 7b, 2026-12-23 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.45 | 7.6 | 7.6 | 7.6 | 7e4faf355 |
| Grading 7b, 2026-12-23 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.3 | 7.5 | 8.0 | 7.75 | 7e4faf355 |
| Grading 7b, 2026-12-23 | C, familiar patterns and forgiving input | Jakob, Postel | 7.9 | 7.5 | 8.4 | 7.95 | 7e4faf355 |
| Grading 7b, 2026-12-23 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.05 | 8.0 | 8.5 | 8.25 | 7e4faf355 |
| Grading 8, 2026-12-24 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.6 | 8.1 | 7.8 | 7.95 | 14a6ff85c |
| Grading 8, 2026-12-24 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.75 | 8.0 | 8.0 | 8.0 | 14a6ff85c |
| Grading 8, 2026-12-24 | C, familiar patterns and forgiving input | Jakob, Postel | 7.95 | 8.2 | 8.0 | 8.1 | 14a6ff85c |
| Grading 8, 2026-12-24 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.25 | 8.3 | 8.3 | 8.3 | 14a6ff85c |
| Grading 9, 2026-12-27 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.95 | 8.1 | 7.9 | 8.0 | 23594f70e |
| Grading 9, 2026-12-27 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 8.0 | 8.0 | 8.1 | 8.05 | 23594f70e |
| Grading 9, 2026-12-27 | C, familiar patterns and forgiving input | Jakob, Postel | 8.1 | 8.0 | 8.1 | 8.05 | 23594f70e |
| Grading 9, 2026-12-27 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.3 | 8.3 | 8.2 | 8.25 | 23594f70e |
| Grading 10, 2026-12-28 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 8.0 | 8.2 | 7.7 | 7.95 | e6e0a2451 |
| Grading 10, 2026-12-28 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 8.05 | 8.3 | 7.9 | 8.1 | e6e0a2451 |
| Grading 10, 2026-12-28 | C, familiar patterns and forgiving input | Jakob, Postel | 8.05 | 8.3 | 8.2 | 8.25 | e6e0a2451 |
| Grading 10, 2026-12-28 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.25 | 8.5 | 8.3 | 8.4 | e6e0a2451 |
| Grading 11, 2026-12-28 | A, perception and layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.95 | 7.9 | 7.4 | 7.65 | b4e0f530b |
| Grading 11, 2026-12-28 | B, decisions and memory | Cognitive Load, Hick, Miller, Serial Position, Tesler | 8.1 | 7.8 | 7.9 | 7.85 | b4e0f530b |
| Grading 11, 2026-12-28 | C, familiar patterns and forgiving input | Jakob, Postel | 8.25 | 8.3 | 8.3 | 8.3 | b4e0f530b |
| Grading 11, 2026-12-28 | D, time, progress and the end | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 8.4 | 8.2 | 7.8 | 8.0 | b4e0f530b |

The four baseline rows use the full 81-picture set, and later runs compare with them. A first grading of the same commit on
34 scenes gave A 4.7, B 4.2, C 4.2, D 5.0; it is not comparable. Seven scenes (the moment after each action, and slow
saving) were added before any UI change. That first set also showed no warning for a badly formed answer only because
the capture skipped key events; typed with real keys, the warning appears.

The first Sonnet grading of the 81 pictures was voided: that seat had consulted an advisor model, so its numbers were not its own. It graded again, alone. Every panel, tester and critic brief now forbids outside help, and the session log is checked for it. Eight of the eleven baseline testers had also consulted one; their runs stand as failures, since help could only have made a pass more likely.

## Result, 2027-01-02 (Sol and Opus)

**7.975 out of 10 on `eb2e85531`.** This was the highest of the three rounds. It fell short of 9.0.
The third approach improved on the previous best by 0.0375.
The scores apply to the named commits. Other changes have since landed on main.

The owner resumed the work with GPT-6.2 Sol and Claude Opus 5.6, both at high effort. Each member graded all
four phases in one sitting. Both received the same rubric, context, owner decisions and 81 screenshots. The
previous Sonnet and Opus results are a separate series.

Each grader scores a phase separately from its individual laws. The two phase scores carry equal weight.
The overall grade averages the four exact phase means. Each first-time user must reach the requested outcome
without a dead end or serious wrong turn. We record smaller hesitations separately.

The stopping rule applies when “three gradings in a row, each after a different approach, fail to beat the
best mean by 0.2”. We counted 12c, 13 and 14 because each followed a different approach. The first grading,
12c, had no earlier Sol and Opus mean to beat. That leaves two same-panel comparisons.
Grading 13 fell 0.0875 below 12c. Grading 14 beat 12c by 0.0375. Even the full range of these three grades
is only 0.125. We ended the run on that interpretation of the rule.

A fresh auditor examined all 81 scenes before the changes. We checked the 50 observations against the running
site and source. We kept the branding, scoring and grade rules and the restriction on adding existing accounts.
All checks used fictional data on a local installation.

Two intermediate builds received no grade. Two checks failed on `7d59cabc0` and were fixed in #181. A first-time
teacher on `2d7f53d19` abandoned a search for a previously graded answer in the ungraded queue. Both scores were
stored, but the dead end still failed the visit. The change-score panel now links to the gradebook (#182).

### Comparable results

| Grading | Merged build | A | B | C | D | Mean | Browser checks | Journeys |
|---|---|---:|---:|---:|---:|---:|---:|---:|
| 12c | `0341f72cf` | 7.95 | 7.95 | 8.2 | 7.65 | **7.9375** | 185 | 11/11 |
| 13 | `7f367a9e3` | 7.8 | 7.85 | 8.0 | 7.75 | **7.85** | 187 | 11/11 |
| 14 | `eb2e85531` | 7.85 | 7.95 | 8.25 | 7.85 | **7.975** | 188 | 11/11 |

The letters refer to the phases in the table below. The 12c column gives the first post-change reading. A single
grading cannot separate the effect of a change from variation between graders.

### Final grade-all scorecard

| Phase | Laws | 12c mean | 14 Sol | 14 Opus | 14 mean | Main remaining issue |
|---|---|---:|---:|---:|---:|---|
| A, layout | Aesthetic-Usability, Proximity, Von Restorff, Fitts | 7.95 | 7.5 | 8.2 | 7.85 | Proximity. The editable score is above the answer comparison on a phone (`t6-adjust-p`). |
| B, decisions | Cognitive Load, Hick, Miller, Serial Position, Tesler | 7.95 | 7.8 | 8.1 | 7.95 | Cognitive Load. The join hint explains several formats before the key box appears (`s1-join-d`). |
| C, familiar patterns | Jakob, Postel | 8.20 | 8.0 | 8.5 | 8.25 | Jakob. Code, number, key and word are hard to map to the two fields (`s1-join-wrong-d`). |
| D, progress | Doherty, Goal-Gradient, Zeigarnik, Peak-End | 7.65 | 7.2 | 8.5 | 7.85 | Doherty. The student sees elapsed time without a time for the next update (`s4-saving-p`). |

| Phase | Law | Sol | Opus |
|---|---|---|---|
| A | Aesthetic-Usability | 8.0 | 8.0 |
| A | Proximity | 7.0 | 8.0 |
| A | Von Restorff | 8.0 | 8.0 |
| A | Fitts | 7.0 | 8.0 |
| B | Cognitive Load | 7.0 | 7.0 |
| B | Hick | 7.0 | 8.0 |
| B | Miller | 8.0 | 8.0 |
| B | Serial Position | 8.0 | 9.0 |
| B | Tesler | 8.0 | 8.0 |
| C | Jakob | 8.0 | 8.0 |
| C | Postel | 8.0 | 9.0 |
| D | Doherty | 6.0 | 8.0 |
| D | Goal-Gradient | 8.0 | 9.0 |
| D | Zeigarnik | 7.0 | 9.0 |
| D | Peak-End | 8.0 | 8.0 |

Both members had a single grading brief. Each activity log lists only the matching prompt and 81 distinct image
paths. Opus returned 82 matching file records. Sol’s provider omitted individual read statuses. The returned
prompt matched byte for byte. After grading, Sol confirmed seeing every image and no outside review material,
earlier evaluations or desired result. That confirmation was separate from grading. The evidence logs are kept
outside the public repository.

A and D tied for lowest. Start with how teachers compare an answer and edit its score, and what students see
during a slow check. The teacher’s slow save already displays a retry countdown. Changing students during a
pending save is intentionally blocked to protect the grade. A full-page capture led Opus to infer a long scroll
to Save. In a browser, the enabled button stayed at the bottom of the viewport at three scroll positions on both
screen sizes. The grade stands.

The starter library also shows all 15 prompts before filtering. The malformed-answer hint can suggest removing
part of an expression, even though the original input stays intact and no try is spent. The current test
explicitly checks that hint.

### What changed in each round

1. **Shared controls and recovery.** Class setup shows the next step, class entry accepts corrections and
   sign-in cards can be hidden while sharing a screen (#140, #142, #177, #183). Changes to the picker,
   navigation, deadlines and assignment visibility protect existing work (#149, #152, #156, #172). Results
   distinguish missing work from a recorded zero. Students can resume an unchecked edit and teachers can recover
   feedback drafts and change an existing score (#144, #146, #163, #167, #171, #181, #182).
2. **Starting and finishing work.** Teachers can choose a student beside the grading count, see a retry delay
   and return to the last saved score. Sign-in explains both roles and the separate key field. The publishing
   confirmation counts questions drawn from pools. Feedback distinguishes an assignment comment from a question
   comment (#185–#188).
3. **Keeping context between actions.** The score receipt identifies the previous student after advancing.
   Choosing a student and skipping an answer have distinct controls. Class cards show where to open the class.
   The missing count on Home describes the recent 14-day list. The teacher can review picked questions,
   including math and repeated titles, and return to their rows. Results group unfinished work for follow-up.
   The help list distinguishes finished work from scored work (#189–#191).

Each change had a fresh review, relevant tests and matching before and after pictures at 1280×800 and 390×844.
On the final application commit all 188 browser groups passed together. All 1,049 original assertions remain.
The Vue build, generated assets, both simulation suites, ten question scripts, two sign-in privacy checks and
eleven scripted outcomes passed.

The first full browser run on this commit timed out at sign-in for the missed-work test. It passed alone and in
the full rerun. One pendulum run flagged 0.054 in the page HTML. Three isolated replays found the string only
in a MathJax SVG width selector. The full simulation rerun passed unchanged. A random question with a correct
length of 0.054 m can trigger the check again. Four pending Playwright callbacks were logged near the end
of capture. All 81 scenes matched the inventory and the last two
saved-grade images were checked visually.

### First-time use

All 11 visits on each graded build finished without a dead end or serious wrong turn. Each visit used a new
Claude Sonnet 5.6 session at high effort with a plain task and access to the local app. We restored the
fictional classes between visits and verified all six writes in the database. On `eb2e85531`, the teacher saw
the completed homework with 30 of 30. For the correction task the database kept both tries, 16 then 4.

- Teachers opened the right class and added the two students. Open still sounded like a status to one teacher.
  Another could not tell whether the sign-in cards had printed.
- The teacher assigned three existing equation questions and changed the suggested Monday to Saturday. The
  default advances weekend dates to Monday. The Number heading still took interpretation.
- The teacher correctly separated started work from finished work. The automation tool twice failed to target
  Results as a separate link. Clicking the word opened the right page. Code inspection showed the assignment
  title link covers the label. Its accessible name is the title, which matters for keyboard and voice use.
- To compare students, the teacher went back once and checked the gradebook. Regular assignments remained
  ambiguous. The May need help list omits practice, extra credit, hidden work, uncounted categories, legacy assessments
  and work awaiting external dates.
  Work waiting for a grade can count as finished.
- Start grading opened a different student first. Choose student led to the intended one. Both scores and the
  comment were stored. The teacher scrolled back after changing the second score.
- Students joined and found the two upcoming deadlines. One expected both class number and secret word to be
  visible immediately. Another checked Assignments to see whether the time windows on Home hid work.
- Two students wondered whether Check answer actually submits work. Both completed their tasks. The last student
  found both comments and the missed question directly from Home, but the graded homework title also contained
  the word practice. The same word labels a separate ungraded action.

The class progress count can cover a longer period than Home. A refresh or browser Back can restart the grading
count. The response shown for a graded version can be the last try even when an earlier try earned the score.
Customized sign-in templates may need the same heading change. The missed-work card checks for an active course.
Code review suggests an older LatePass page could use up a pass after class ends without reopening the work.
This possibility has not been reproduced or fixed.

## Result, 2026-12-28 (fifth run)

**9.0 was not reached.** The last mean is **7.95** (grading 11, merged build b4e0f530b). The best is 8.18 (grading 10,
e6e0a2451), an earlier build. Gradings 9, 10 and 11 gave 8.09, 8.18 and 7.95, each after a different approach, and none
beat the best by 0.2, so the run's stop rule ended the rounds. The graded builds also hold other sessions' work merged
in the same days (statistics questions and their controls), and one grading of a build cannot separate a change's effect
from variation between graders.

The three approaches: each screen redesigned from the person's job, subtraction first, from a fresh auditor's brief
(GitHub #89, #90, #91, #93, #95, #96, #100 and #101); each fault the graders named turned into a rule for every screen
(#102, #103, #107, #110); and the shared layout pieces changed once (#111).

Each grader opened only the 81 pictures and its own prompt; at grading 11 the Opus grader also listed its grading folder,
which held the two prompt files. No earlier score or target reached either. Every grading used the same two models at
high effort; grading 11 ran them through another provider instance.

**The last round's layout change brought two faults**, both visible beside grading 10's pictures and both still there.
Most signed-in pages (home, the class and assignment pages with their tabs, Grades, the student page, grading) now end
about 240 px short of the Gradebook, the filled Students list and the question screens on a laptop, so the right edge
jumps between tabs. And on a phone the "Add students" button crowds the class name above it.

Both were fixed after the grading, at the owner's request, by going back to one width; an existing quiz can also no longer
be saved with its number of takes left blank. That build has not been graded.

Checks on b4e0f530b: `tests/ui_seed/check.py` 139 of 140, the one failure being a measurement taken between two draws
of the player's card (the check now waits half a second first, and passed six times in a row); the Vue build with no file
changes; `tests/sims_all.sh` and `tests/sim_pack_roles.sh` passed.

Fresh-user pass on the same build: all 11 journeys reached the right end state with no dead end and no serious wrong turn,
one new Sonnet 5.6 tester each, in three batches from restored data. T2, T3, T6, S1, S3 and S4 were checked in the
database. The first testers for T3, T6 and S4 were started before the data had been restored; they were cancelled at once,
and new testers ran those journeys on restored data. Three testers went back once: one to pick a student to grade, one to
compare two students, one to check the result. All 11 named something that confused them, so none would pass the stricter
rule under "How a run is judged". Testers opened only their task and their own screenshots, and used the permitted page
snapshot; one noted that it showed a hidden label naming the next student to grade.

## Result, 2026-12-24 (fourth run)

The mean of the four phase means is **8.09** (grading 8, merged build 14a6ff85c; 7.89 before). **9.0 has not been
reached.** Both members opened only the 81 pictures and their own prompt and wrote only their result file; one also
listed the file names in its grading folder. No earlier score was in what either session loaded.

What changed. A fresh auditor, who did not grade, listed what kept each screen under 9, and whole-app sweeps worked
through that list (GitHub #74 to #81): one page frame and button scale, one set of words and date formats, then the
teacher class and roster, assignment authoring, gradebook and grading, the assignment player, sign-in, joining and the
student pages, and a second sweep from a second audit. For this grading the graders' list of decided choices was cut
to the owner's three (branding, scoring and what counts, adding students by name), so earlier agent choices could be
named again.

Checks on 14a6ff85c: all 54 `tests/ui_seed/check.py` groups (one passed on a second run after a page load timed out),
the Vue build with no file changes, `tests/sims_all.sh`, and `tests/sim_pack_roles.sh` (on a second run after a
browser network error).

Fresh-user pass on the same build: all 11 journeys reached the right end state with no dead end and no serious wrong turn, one new
Sonnet 5.6 tester each. Journeys that change data were checked in the database, and run in separate batches from
restored data. Testers still named small doubts, so most would fail the stricter rule under "How a run is judged".
The join tester paused at the folded class key box (listed first under "Still open"). One tester printed its own
page snapshot file to find buttons; it holds what the permitted snapshot command shows.

## Result, 2026-12-23 (third run)

The owner asked to work to 9.0 with the same panel. The mean of the four phase means is **7.89** (grading 7b; 7.38
before this run, 7.71 at grading 5, 7.68 at grading 6). **9.0 was not reached.** In place of the two-grading limit the
run used a default stop rule, not one the owner set: two gradings in a row each gaining under 0.3.

**Gradings 5, 6 and 7 were not blind to the previous result.** Each grader's session loaded a saved project note that
said the second run finished at 7.38 of 8.0. Gradings 1 to 4 had no such note. The note was removed and grading 7's
pictures were graded again with the same panel and prompts (7b), which is the number reported here. Gradings 5 and 6
were not measured again. The same pictures scored 7.81 with the note and 7.89 without it. One repeat cannot separate
the note's effect from run-to-run variation; single members' phase scores moved by up to 0.4.

At 7b each member opened only the 81 pictures and its own prompt, and wrote only its result file. The sessions also
loaded the project's standing notes and recent commit titles, which by then held no score.

Fresh-user pass on the graded build (7e4faf355): all 11 journeys reached the right end state with no dead end and no
serious wrong turn; journeys that change data were checked in the database. In the first batch the join-a-class tester
added a student while the who-needs-help tester was looking, so that journey was run again alone on restored data.
The first who-needs-help tester also read saved page snapshots, against its rules; the rerun did not.

On the same build all 21 `tests/ui_seed/check.py` groups and the interactive-simulation role tests passed. One check
changed its rule with the design: the saved score of a one-question page must now show in the question heading and
nowhere else (before, it had to stay out of the heading).

## Grading 6, 2026-12-23

The mean of the four phase means is **7.68** (7.71 at grading 5): flat. Part of it was our own longer May need help
note. The round after it folds that note away, makes only links look like links, and declines the rest, with the
reason, under Choices already decided.

## Grading 5, 2026-12-23

The mean of the four phase means is **7.71** (7.38 at grading 4). Phase D is over 8.0; A, B and C are not. Every gap it
named was either fixed in the round after it or declined, with the reason, under Choices already decided.

## Result, 2026-12-23 (second run)

The mean of the four phase means is **7.38** (6.85 before this run, 7.24 at grading 3). The target of 8.0 was **not
reached**. Grading 4 was the last allowed. Both gradings had the same panel, effort, rubric and 81 scenes, and each
member's session log shows the 81 pictures and its own prompt and nothing else.

Fresh-user pass on the graded build (331f8f95c): all 11 journeys reached the right end state with no dead end and no
serious wrong turn. Sessions ran side by side on one restored database, in two batches so that no two changed the
same work. This is the owner's pass rule of 2026-12-22; under the stricter rule higher up (no hesitation, no unknown
word, no going back) several would fail, mostly on words.

On the same build: `tests/ui_seed/check.py` 21 of 21 and a Vue build that leaves the committed files unchanged. The
interactive-simulation role tests passed on the commit before the last one-string revert.

## Result, 2026-12-22

The mean of the four phase means is **6.85** (baseline 4.45, grading 1 6.71). The target of 8.0 was **not reached**.
Grading 2 was the last allowed, so the run ends here. Grading 2 had the same panel, effort, rubric and 81 scenes; its
list of decided choices had three more entries. Both session logs were checked: each member opened the 81 pictures
and its own prompt, and used nothing else.

Final fresh-user pass on the same build: all 11 journeys reached the right end state with no dead end and no serious
wrong turn (tasks that change data were checked in the database). Small confusions they reported are under Still open.

All `tests/ui_seed/check.py` groups passed (19 of 19). The role test of the interactive simulations found two
save-on-close checks that the three-second autosave had overtaken; their timing was fixed and they now require the
request the page sends as it closes.

## Void grading, 2026-12-22 (merged build 0a2a8e101, after the task-first pass)

Both members graded the full 81-picture set. The phone picture of a score being saved showed "Saved": closing the
laptop page had released the held save, which reached the server before the phone picture was taken. The scores are
therefore void and are not in the scorecard. Their gaps were used as a worklist for a second structural pass. The
capture script now restores the data before each picture of that scene. The baseline picture of the same scene was
checked and shows "Saving...".

No phase is locked: both gradings judged all four phases at once. The kept choices are under Choices already decided.

## Phase A: locked

## Phase B: locked

## Phase C: locked

## Phase D: locked

## Choices already decided (don't reopen as new findings)

Only the owner's decisions are closed to graders: branding, how answers are scored and what counts toward a grade, and
adding students by name (a teacher cannot enrol existing accounts). The rest records what agents chose and why;
a later run may reopen any of it.

- **Pass 1 is task-first.** Before the phase rounds, one structural pass of small changes fixes what stopped the
  fresh users: one header, status in words, a to-do list, a way to add students, a simpler way to make an
  assignment, a clear ending. The phases then tune and lock the result.
- **Words.** Say *class* (not course), *assignment* (not assessment), *Students* (not Roster), *Grades* for a student's
  gradebook, *turn in* for sending a whole assignment, *check answer* for one auto-scored question, *Sign in* and
  *Sign out*. Changed screen by screen, never by a global replace. Admin and authoring screens keep their terms.
- **One header.** Logo, "My classes", the class tabs and one labelled **Menu**. The first tab is "Assignments". On a phone the tabs are
  Assignments, Students and Gradebook or Grades, and Messages moves into the Menu; Forums and Calendar are there on both sizes.
  The home page has no "My classes" tab: the name at the top leads there. A student with exactly one class has its tabs on
  the home page too. On a phone "My classes" is the link above the title, so the class tabs are the one bar.
- **Adding students.** A teacher types or pastes names and gets temporary passwords to hand out. It has its own
  switch, `stem_add_students_by_name`. `allowinstraddstus` stays off: it would let a teacher take over an account.
- **To do and past due.** To do holds only work that can still be done. Work past due and never turned in is
  listed under it as "Past due, not turned in", with a Practice link and no Start button (run 3, 2026-12-23: it
  had no link before). "Ask for more time" beside it opens a message with the assignment named. An earlier choice to leave it out was reversed after it was missed twice.
- **May need help** says why in words, not with a second score, so it cannot disagree with the gradebook.
- **Saving an answer.** A typed answer is saved by itself after three seconds; "Check answer" checks one question,
  "Turn in" sends the assignment.
- **Lost replies and stale saves were left out for data safety** (run 4). Keeping newer text through a late reply,
  sending an answer again, and saving an emptied answer were built and taken out: each version could lose or empty an
  answer that was already saved, for example from an older open tab. The player sends, saves and takes in replies as it
  did before. A real fix starts on the server: it has to refuse a save that is older than what it holds. Until then the
  page only says what is going on. `check_saved_answer_kept_on_leaving` and `check_old_tab_keeps_newer_answers` hold the
  two cases that must never get worse.
- **Rare tools fold away** behind "More", "Options" and "Tries and points".
  Do not re-expand them.
- **One action bar.** Settings, review, the picker, grading and a new assignment end in the same bar at the foot of the
  window: the button at the left edge, Undo or Skip after it, then the words. The words come last so that no button moves
  when they change.
- **One width.** Every class page is the same 60rem column (`--stem-column`), so no edge jumps between tabs; only a wide
  table of data may go past it. A narrower column for lists and forms was tried and reversed at the owner's request.
- **Question picker.** While building an assignment the question type leads each question's text; other columns are a
  profile setting. The rows stand under headings by type, each with its count, in the list's own order. The bar at the foot of
  the window says how many it adds. Leaving with questions checked asks first.
- **A new assignment is one path.** "1 Name, 2 Questions, 3 Assign" stands on each of its pages, in place of the tabs,
  until it is assigned. Settings waits under "…" until then.
- **Assignment settings.** Due comes first. Leaving with something changed asks first.
  Hiding an assignment that students have started says what that does to them.
- **Assigned with nobody in the class** says the assignment is ready and that students will see it once they are added.
- **A class list file.** The browser reads a .csv or .xlsx (its first sheet) into the names box, where the teacher checks it
  before anybody is added. The file is never sent. An older .xls is refused with how to save it as .csv.
  Two columns without headings are first name, then last name, as when pasted; the page says so and can swap them. A
  line that may be a heading or a total is marked, with "Leave out" beside it.
- **Translations.** New titles on the server pages have no German strings yet; the player's have.
- **Same numbers.** A question that gives every student the same numbers says so in words.
- **Due time.** A new assignment keeps the class's own stored due time.
- **Grading queue.** A directly opened answer joins the queue only when it is single-attempt work that is waiting.
- **One frame.** `myopenstem-frame.css` loads last and holds the column, title block, buttons, fields, notices and links
  of every screen; its values are tokens in `myopenstem-theme.css`. Teachers and students share one centred 60rem
  column, and the header and breadcrumb share its edges. Only a wide table of data may run wider. A page's own sheet
  says only what is special about that page: change the frame rather than override it.
- **More.** The class page has no left column. What can be added besides an assignment, and its rare links, sit in one
  "More" button on the title row, as on every other class page.
- **Leaving new passwords.** Until the list of new students is printed or copied, leaving the page asks first. After
  that the way on becomes the filled button. A phone puts Copy first and a laptop puts Print first. The passwords are
  never shown again: they are not kept, and new sign-in cards can be made at any time.

Declined after grading 5, with the reason:

- **The rust rule under titles** stays: it is the brand accent.
- **Topic headings in the question library:** the library has no topic data, and splitting the seed library would
  change the test data, not the product.
- **Folding the tools on an empty class page** would hide copy and import from a new teacher.
- **An answer key while grading:** the written question has no key, so this is a new feature.
- **A progress bar part for a retry:** a retry already has its own part and its own words.
- **A "New" tag on feedback:** the app does not record which comments were read.
- **"Try again" on a slow check:** a second send is not always safe. The server locks the record and compares try
  counts, but on a question's first load the page can hold a count for part 1 only, and the server skips parts it was
  sent no count for. Sending a question again when only a later part was answered could use a second try. A second send
  after a success is answered "Submission rejected", not with the score. The page counts the seconds and says to keep it
  open. A press still waits for a save that is on its way, and the page says that too.
- **"(3 of 5 answered)" beside a score and "(in progress)" beside another** are two states, and each says what it means.
- **Fewer columns on the student page:** a teacher uses the time and last-changed columns.
- **Reordering or grouping the class page by date:** the class order is the teacher's; each card says Open, Not open yet
  or Past due.
- **Accepting fractions or "8/2" where a number is asked for:** that changes how answers are graded, which is set by
  the question. The message says what the question takes.
- **Status words, links and dates.** "Open", "Past due" and "Not open yet" are dark text. In a class card the title and
  its links are underlined, and so is "to grade" in the gradebook. Scores and Last Access dates underline on hover.
- **May need help** shows "Most urgent first."; the rule is folded under "Why are they listed?".
- **A locked assignment** offers "Make a copy to edit". The copy starts hidden from students.
- **Settings** pages are titled and trailed with the assignment's name.
- **"Try again" buttons while an answer or score is still being saved:** a resend can use up a second try.
- **Buttons for more time or excusing before a row is checked:** they appear once one is.
- **Answered questions** fill their number and carry a neutral dot, called "Answered". A check means right, a cross a miss.
- **Topic headings in the question library:** the questions carry no topic data.
- **A hint about each question's answer** before or after a mistake is content, written with the question.
- Declined earlier and still so: removing **Details** from the question header (it holds the points, the licence and the
  try history).
- **Undoing a whole add of students** would delete accounts. Unenroll on the Students page takes a student out of the class.

## Still open (carry forward)

From grading 11 and the fresh users of the fifth run. "Both" means both members named it.

- With one width again, a button on a wide row sits far from the words it is for, which the narrow column was meant to
  cure.
- Both: a score changed high on the score-review screen is saved by a button more than a screen lower (t6-adjust).
- Both: after adding students, the print, copy and next buttons and the setup steps sit between each other and the
  password list; the passwords are still shown only once.
- Both: a student's page lists wrong answers without the question or the right answer (t5-student).
- Both: gradebook columns stack four lines of heading over mixed points, words and counts, with no totals; Filter and
  Show look like the same thing (t4-gradebook).
- Both: joining names four things, a code, an ID, a link and a key (s1-join).
- Both: the drop zone inside the names box reads as a second field (t2-roster-empty).
- Both: "is ready, students will see it once you add them" reads as half done (t3-published).
- Both: a slow save or check has no way to stop or send again. Left out: a second check could count the answer twice, and
  moving on before a score is saved could lose it. Both also named having to keep the page open during a slow check.
- Both: the last row under "Trouble with" is laid out unlike the rest, and after assigning, the setup steps read out of
  order (t3-published).
- After a wrong answer the links under the button move up 20 px about 0.2 s after the card appears.
- Fresh users: "Check answer" does not say it hands the answer in, and stays after "Correct"; due dates in lists carry no
  time; the teacher's note on a question is below the fold on a phone; the ready message offers no join link;
  "Start grading (4)" opens the oldest answer and does not say what the 4 counts.

For the owner, seen by reviews and not changed:

- "Grade all" stores an emptied score box as 0.
- A started quiz not yet due counts as 0 in the gradebook percent.
- Older group assessments with "Grade one per group": erasing the shown note also erases the partner's; a score typed only
  in the second partner's box with release can leave the first partner's queued LMS grade old.
- A stale second tab on the Questions tab can put old points back on other questions and still say saved.
- The starter question library has no topics to group by.

### From grading 8

The list below is from grading 8 and was not re-checked one by one; several items are fixed.

From grading 8, ranked by how often the two members named it:

- Fix first: joining hides the class key behind "I was given a class key" (the last sweep folded it). A fresh user
  with a key paused there, and it costs one more tap than before. Show the box again.
- The score-review screen has no filled main button, and its Save is small and at the far end (t6-adjust).
- Grading: Enter saves and stays while the filled button saves and moves on; three ways to save (t6-grade-written).
- Messages is a tab on a laptop and sits in Menu on a phone.
- A slow check offers no "Try again" and leaves "Skip for now" live. Sending again needs the server to refuse older
  saves first (see "Lost replies and stale saves").
- A question answered wrong with tries left has no mark on its number tab (s4-wrong).
- The unreadable-answer message does not name what is wrong (s4-unreadable).
- Grades page: the action links are small on a phone, open work has no action, and it is listed last (s5-grades).
- The gradebook's "work not graded yet counts as 0" note is hard to read and the percent looks final (t4-gradebook).
- "Grade work" opens the oldest answer at once; a fresh user wanted to pick the student first.

From the fresh users of this run: "Check answer" does not say that it hands the answer in; the heading "2 due in the
next 7 days" reads as if other work might be missing; the gradebook does not show that an assignment's title opens
who has finished.

The older lists below are from earlier runs and were not re-checked one by one.

### Older lists

From gradings 7 and 7b and the last fresh users, not fixed (no grading follows):

- S, both: a student's page gives two totals without saying why, "10 of 90 points" on graded work and "10 of 100" in
  the grade box (t5-student).
- M: a started quiz that is not yet due counts as 0 in the gradebook percent (t4-gradebook). This is grading policy,
  so it is the owner's call.
- S: a student who joins late is listed as most urgent for work that was due before they joined.
- S: the May need help line does not say when the student was last on, and "no graded work yet" can read as work
  waiting for the teacher.
- S: "Check answer" does not say that it hands the answer in; after the last answer only the progress page says the
  teacher can see it.
- S: after assigning to an empty class it is unclear whether the job is done.
- S: the join form says "Class ID" and "Class key", not the words a teacher would write on a board.
- S: the student's home page names an assignment with a comment but shows neither the comment nor the score.
- M, both: on a phone the question library has tall cards and the first question sits far down (t3-library).
- S: some text links on phones ("Message", "See names") are under 44 px tall.
- S: "Add something else" is a select used as a menu (turned down earlier).
- S, both: a slow save or check has no "Try again"; left out, since sending again could use a second try.
- M, both: the self-join details are four separate items, with no single link to copy (t2-add-students).
- S: a started assignment says points can still change but shows no field or edit mark for them (t3-questions).
- S: the only link into an unstarted assignment's grade is a one-character dash (t5-student).

The lists below date from the first two runs. The third run fixed some of them and did not re-check the rest one by one.

- S: the site admin's question picker can load an empty library list until a library is chosen again.

From grading 4, not fixed (no grading follows it). "Both" means both members named it.

- S, both: after saving a score, "Grading 1 of 4" and its empty bar do not move (t6-saved).
- M, both: assignment settings use typed date boxes while the new-assignment page uses date pickers (t3-settings).
- M, both: the student class page lists unfinished work twice, under To do or Past due and again under All class
  work, which was kept open on purpose (s2-course).
- M, both: the question library has several overlapping ways to search and add (t3-library).
- S, both: a slow check or save shows a spinner with no word on whether the answer is safe (s4-saving, t6-saving).
- S, both: "Review your work" sits indented under a paler "Next" button on the finish screen (s3-done).
- S, both: teacher class cards repeat the instructions and the late-pass line on every assignment (t3-course).
- M: the content column's left edge and width differ between student screens (s2-course, s3-start, s5-feedback).
- M, both: on a new assignment the steps run past the whole library before "Assign to students" (t3-new-draft).
- S: the gradebook shows unfinished past-due work as a plain score (t4-gradebook).
- S, both: roster rules are broken across columns and the Actions menus are very wide (t2-roster).
- S: names on the phone results page are small touch targets; the phone gradebook cuts its second column.
- S: disabled buttons look close to live ones (t3-library).
- S, both: after a wrong answer "Next question" sits inside the result box, away from "Check answer" (s4-wrong).
- S: the grading count does not match the student's place in the waiting list (t6-grade-written).

From the final fresh users:

- S: homework has no closing message after the last question; "Progress saved" does not say the teacher can see it.
- S: the two late-work messages differ: "ask your teacher" on one, "you can still practice" on the other.
- S: the join form says "Class ID" and "Class key", not the words a teacher would write on a board.
- S: "Check answer" does not say that it counts as a try and as handing the answer in.
- S: after assigning to an empty class it is unclear whether the job is done.
- S: the sticky save bar can cover the score box just typed in (grading, laptop).
- S: the student's home page does not point to new feedback.

## Second run, started 2026-12-22

The owner asked to fix the open gaps first and then work to 8.0, with at most two more gradings. All gap fixes land
before the next grading. Same panel, effort, rubric and 81 scenes.

Choices made while fixing:

- **Each assignment is listed once** on the class page: what is in To do or past due is left out of the list under
  it. Finished work is a short card under "Done"; what is left is headed "Other class work" (run 3; before, all class work stayed open and repeated what was due).
- **"1 of 4 done"** on a student's class page counts everything that has opened, whatever its age, and leaves out
  excused work and work whose prerequisite is not met. It is a label: no grade reads it.
- **No "New" mark on teacher feedback.** Saving feedback keeps its text but not when it was written, so a mark could
  not tell feedback added after the student's last visit from feedback already read.
- **A student joins from the home page** when they are in no class: the same form and the same class key check as
  Join class in the Menu, and they land on the class page.
- **The result of a check sits under the answer**, above the button. One line in the same place says what to type,
  whether the answer is saved, and why a press sent nothing (run 4).
- **Numbered steps are the question switcher**: no separate arrows, and the math keyboard switch is in the three-dot
  menu (run 3).
- **Class order is the teacher's.** The class page is not regrouped by date.
- **New class.** Three steps (students, assignment, assigned) show until all are done, with one filled button.
- **Unreadable answers** are not sent on the first press, so they use no try. A second press sends the answer as it is,
  because the page can be wrong about what it can read (run 4).
- **An open question has one line above it**: the way back, the name, how it is going and the menu. The class tabs stay
  over that line, as on every other page.
- **A quiz is turned in from under its last question**, or under any once all are answered. Before that, "Turn in early"
  is in the three-dot menu. "See all questions" is there on homework (run 4).
- **Temporary passwords** are not made reprintable.
- **Teacher's class page** lists the items first and the view switches after them.
- **Grading 3 locks** add one fact a still picture cannot show: on a phone "Add selected questions" stays on screen
  while the list scrolls.

Still open from the gap fixes:

- S: the player drops a checked answer from its auto-save queue 100ms after the press. A move to the next question
  inside that window (only a script is that fast) saves it again, and the teacher is told it was never scored. The
  seed script now waits. A fix would clear the queue in `submitQuestion` before the request is marked done.

## Scenes

Fixed before the baseline: every grade uses the whole set, so scores compare. `tests/ui_seed/capture.py` takes them
all from a restored copy of the data; the steps for each scene are in that file.

| Id | Phase | Screen and state | Captured |
|---|---|---|---|
| t1-signin | A B C D | Sign-in page, not signed in | laptop, phone as signed out |
| t1-signin-wrong | A B C D | Sign-in page after a failed sign-in (Typed a username and a wrong password and pressed Enter) | laptop, phone as signed out |
| t1-home | A B C D | Teacher's home page, one course with students | laptop, phone as rrivera |
| t1-home-new | A B C D | New teacher's home page, one empty course | laptop, phone as nalvarez |
| t2-course-empty | A B C D | Teacher's course page: brand-new course, no students, no assignments | laptop, phone as nalvarez |
| t2-roster-empty | A B C D | Teacher's roster: no students yet | laptop, phone as nalvarez |
| t2-add-students | A B C D | Teacher's roster with the way to add students opened (Clicked to open the enrollment options) | laptop, phone as nalvarez |
| t2-roster | A B C D | Teacher's roster with eight students | laptop, phone as rrivera |
| t3-course | A B C D | Teacher's course page with five assignments | laptop, phone as rrivera |
| t3-create | A B C D | Teacher creating a new assignment | laptop, phone as nalvarez |
| t3-questions | A B C D | Teacher's view of the questions in an assignment | laptop, phone as rrivera |
| t3-settings | A B C D | Teacher's settings for an existing assignment (dates, publishing) | laptop as rrivera |
| t4-gradebook | A B C D | Teacher's gradebook: who has finished and how they scored | laptop, phone as rrivera |
| t4-assignment | A B C D | Teacher's results for one assignment, per student | laptop, phone as rrivera |
| t5-student | A B C D | Teacher looking at one struggling student | laptop, phone as rrivera |
| t6-to-grade | A B C D | Teacher looking for work that needs grading | laptop, phone as rrivera |
| t6-grade-written | A B C D | Teacher grading one student's written answer | laptop, phone as rrivera |
| t6-adjust | A B C D | Teacher reviewing one student's scored work to change a score | laptop, phone as rrivera |
| s1-home-new | A B C D | New student's home page, in no course | laptop, phone as kmorgan |
| s1-join | A B C D | Student joining a course | laptop, phone as kmorgan |
| s1-join-wrong | A B C D | Student joining a course after a mistake (Entered course ID 1 with a wrong key and pressed Enter) | laptop, phone as kmorgan |
| s2-home | A B C D | Student's home page | laptop, phone as jprice |
| s2-course | A B C D | Student's course page: finding what is due | laptop, phone as jprice |
| s5-grades | A B C D | Student's grades | laptop, phone as jprice |
| s5-feedback | A B C D | Student reading feedback on a graded assignment | laptop, phone as jprice |
| s3-start | A B C D | Student about to start a quiz | laptop, phone as jprice |
| s3-question | A B C D | Student on a homework question, nothing typed yet | laptop, phone as jprice |
| s4-unreadable | A B C D | Student on a homework question with a badly formed answer (Typed 4//x with real keys and left the box) | laptop, phone as jprice |
| s4-wrong | A B C D | Student right after a wrong answer on homework (Typed 16 and submitted the question) | laptop, phone as jprice |
| s4-reload | A B C D | Student back on a quiz question after reloading the page (Typed 3, then reloaded the page before submitting) | laptop, phone as jprice |
| s3-ready | A B C D | Student on the last quiz question with all four answered, not yet turned in | laptop, phone as jprice |
| s3-confirm | A B C D | Student being asked to confirm turning in the quiz (Pressed the submit button with all four answered) | laptop, phone as jprice |
| s3-done | A B C D | Student right after turning in the quiz (Pressed submit and confirmed) | laptop, phone as jprice |
| t3-new-draft | A B C D | Teacher right after creating a new assignment, before adding questions (Named it 'Week 1 practice' and created it) | laptop, phone as nalvarez |
| t2-added | A B C D | Teacher after using the app's way of adding students to an empty course (Opened the enrollment options and followed the way to add students) | laptop, phone as nalvarez |
| s1-joined | A B C D | Student right after joining a course (Entered the course ID and key and pressed Enter) | laptop, phone as kmorgan |
| t3-library | A B C D | Teacher choosing questions for a new assignment (Picked the starter question library) | laptop, phone as nalvarez |
| t3-published | A B C D | Teacher right after making a new assignment visible to students (Chose to show it to students in its settings and saved) | laptop, phone as nalvarez |
| s4-saving | A B C D | Student's answer being sent over a slow connection (Typed 10 and pressed submit; no reply from the server yet) | laptop, phone as jprice |
| t6-saving | A B C D | Teacher's score being saved over a slow connection (Gave full credit and pressed save; no reply from the server yet) | laptop, phone as rrivera |
| t6-saved | A B C D | Teacher right after saving a score (Gave full credit and pressed save) | laptop, phone as rrivera |

## Builder notes

- Delegated graders load the project's saved notes and recent commit titles. Keep scores and targets out of both.

- **Stack:** `deploy/nas/compose.yaml` as compose project `moui` on `http://127.0.0.1:8276`, with secrets generated
  outside the repository. Code is baked into the image, so rebuild after a change.
- **Checks:** `tests/ui_seed/check.py` groups; run the ones a change can reach, all of them before the last grade.
- **Data:** fictional only. `tests/ui_seed/` builds it and restores it; see its README.
- **Capture:** `sh tests/ui_seed/reset.sh && python3 tests/ui_seed/capture.py OUTDIR [scene-prefix ...]` takes every
  scene at 1280x800 and 390x844 and writes `OUTDIR/scenes.tsv`, the list the panel prompt is filled from. It restores
  the data before and after anything that writes, so never run it while someone else is using the stack.
