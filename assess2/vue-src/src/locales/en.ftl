# Time units
nth = 
    { $n ->
        [1] first
        [2] second
        [3] third
        [4] fourth
        *[other] {$n}th
    }

seconds = 
    { $n ->
        [one] 1 second
        *[other] {$n} seconds
    }

minutes = 
    { $n ->
        [one] 1 minute
        *[other] {$n} minutes
    }

hours = 
    { $n ->
        [one] 1 hour
        *[other] {$n} hours
    }

longdate = DATETIME($date, dateStyle: "long")

# Basic UI
close = Close
loading = Loading...
intro = Intro and instructions
next = Next
previous = Previous
question_n = Question {$n}
question_n_of = Question {$n} of {$tot}
extracredit = Extra credit
jumptocontent = Skip navigation

# Launch section
launch-continue_assess = Resume
launch-continue_quiz = Resume quiz
launch-continue_homework = Resume homework
launch-retake_assess = Retake
launch-start_assess = Start
launch-start_quiz = Start quiz
launch-start_homework = Start homework
launch-timewarning = This assignment has a time limit. Once you start, the timer does not stop. Are you ready to start?
launch-resetmsg = Teachers: you can reset your attempts on this assignment if desired.
launch-doreset = Reset
launch-view_as_stu = Acting as student: {$name}
launch-scorelist = Results by student
launch-itemanalysis = Results by question
launch-gblinks = Gradebook links
launch-a11ywarn = If you are using a screenreader, you should turn on the drawing accessibility option, and set math entry to calculator-style.

# Closed section
closed-hidden = This assignment is not currently available.
closed-notyet = This assignment is not yet available. It will be available {$sd} until {$ed}.
closed-pastdue = This assignment was due {$ed}.
closed-pasttime = The time limit for this assignment is over.
closed-needprereq = You can’t open this assignment yet.
closed-prereqreq = You need {$str} first.
closed-no_attempts = You have used all your attempts at this assignment.
closed-retakewait = This assignment requires a break between retakes. You can retake the assignment at: {$date}.
closed-latepassn = 
    { $n ->
        [one] You have one LatePass available.
        *[other] You have {$n} LatePasses available.
    }
closed-latepass_needed = 
    { $n ->
        [one] You can use one LatePass to reopen this assignment until {$date}
        *[other] You can use {$n} LatePasses to reopen this assignment until {$date}
    }
closed-practice_no_latepass = You can still open this assignment for practice. It doesn’t change your grade.
closed-practice_w_latepass = You can also open it for practice. It doesn’t change your grade.
closed-will_block_latepass = If you do, you can’t use a LatePass here later.
closed-confirm = Are you sure? If you do, you can’t use a LatePass here later.
closed-can_view_scored = You can review your scored assignment.
closed-view_scored = View scored assignment
closed-use_latepass = 
    { $n ->
        [one] Use LatePass
        *[other] Use {$n} LatePasses
    }
closed-do_practice = Practice
closed-unsubmitted_pastdue = You have work you have not turned in.
closed-unsubmitted_overtime = You have work you have not turned in, and its time limit is over.
closed-submit_now = Turn it in now
closed-exit = Exit
assessment-back_to_course = Back to class
assessment-back = Back
closed-teacher_preview = This assignment is closed to students, but you can preview it.
closed-teacher_preview_button = Preview as a student
closed-teacher_previewall_button = See all questions

# Due dialog
duedialog-due = It is due now
duedialog-nowdue = The time to work on this assignment is over.
duedialog-byq_unsubmitted = You have work you have not turned in.
duedialog-bya_unsubmitted = You have work you have not turned in.
duedialog-submitnow = Turn in

# Set list
setlist-practice = This is practice. It doesn’t change your grade.
setlist-due_at = Due {$date}
setlist-questions =
    { $n ->
        [one] 1 question
        *[other] {$n} questions
    }
setlist-saves = Your answers save as you go, so you can stop and come back.
setlist-saves_timed = Your answers save as you go.
setlist-turn_in_once = You can turn it in once.
setlist-score_at_end = You’ll see your score so far when you turn it in.
setlist-nothing_to_turn_in = There is nothing to turn in.
setlist-no_timelimit = no time limit
setlist-originally_due = Originally due {$date}.
setlist-latepass_used = 
    { $n ->
        [one] You used one LatePass.
        *[other] You used {$n} LatePasses.
    }
setlist-extension = You were granted an extension.
setlist-penalty = A penalty of {$p}% will be applied.
setlist-penalty_after = A penalty of {$p}% will be applied after {$date}.
setlist-penalty_interval = A penalty of {$p}% every {$hrs} hours is being applied for late work; a {$cur}% penalty currently applies.
setlist-penalty_interval_after = A penalty of {$p}% every {$hrs} hours will be applied after {$date}.
setlist-earlybonus = A bonus of {$p}% will be applied until {$date}.
setlist-take = 
    { $n ->
        [one] You can take this assignment one time.
        *[other] You can take this assignment {$n} times.
    }
setlist-take_more = 
    { $n ->
        [one] You can take this assignment one more time.
        *[other] You can take this assignment {$n} more times.
    }
setlist-attempt_inprogress = You have started this assignment.
setlist-cur_attempt_n_of = You are working on attempt {$n} of {$nmax}.
setlist-keep_highest_q = Best attempt on each question recorded as grade.
setlist-keep_highest = Highest scored attempt recorded as grade.
setlist-keep_average = Average score recorded as grade.
setlist-keep_last = Last attempt recorded as grade.
setlist-retake_penalty = A penalty of {$p}% will be applied on the next retake.
setlist-time_expires = Your time ends at {$date}.
setlist-time_expires_wgrace = Your time ends at {$date}. The grace period ends {$grace}.
setlist-time_expired = Your time ended at {$date}.
setlist-time_grace_expires = Your time ended at {$date}. The grace period ends {$grace}.
setlist-timelimit = Time limit: {$time}.
setlist-timelimit_wgrace = Time limit: {$time}, with a grace period of {$grace}.
setlist-timelimit_wgrace_penalty = Time limit: {$time}, with a grace period of {$grace} subject to a {$penalty}% penalty.
setlist-timelimit_extend = Extended from the original {$time}.
setlist-timelimit_restricted = Because of the upcoming due date, your time limit will expire at the due date, {$due}.
setlist-timelimit_wgrace_restricted = Time limit: {$time}, with a grace period which expires at the due date, {$due}.
setlist-timelimit_wgrace_restricted_penalty = Time limit: {$time}, with a grace period subject to a {$penalty}% penalty which expires at the due date, {$due}.
setlist-timelimit_ext = You have {$n} extra minutes on the time limit.
setlist-timelimit_ext_used = You used {$n} extra minutes on the time limit.
setlist-excused = You have been excused from this assignment. It does not count in your grade.
setlist-submitnote = Turn in the work you have so far, so it gets a score.
setlist-submitretake = Turn in the work you have so far, so it gets a score. Then you can take the assignment again.
setlist-latepass_needed = 
    { $n ->
        [one] You can use one LatePass to extend the due date to {$date}
        *[other] You can use {$n} LatePasses to extend the due date to {$date}
    }
setlist-retakewait = 
    { $n ->
        [one] You must wait 1 hour between retakes
        *[other] You must wait {$n} hours between retakes
    }
    
# Group
group-isgroup = This is a group assignment.
group-teacher_auto = This assignment allows students to select their own group members, up to {$n}.
group-teacher_preset = This assignment uses groups that the teacher must create in advance.
group-needpreset = You are not yet a member of a group. Contact your teacher to be added to a group.
group-members = Group members
group-max = max {$n}
group-remove = Remove
group-add = Add to group:
group-select = Select...
group-addbutton = Add

# Password
password-requires = This assignment requires a password.
password-label = Password:

# Question info
qinfo-tryn = Try {$n} of {$nmax}
qinfo-regenn = Version {$n} of {$nmax}
qinfo-tries_remaining = 
    { $n ->
        [one] 1 try on this question remaining
        *[other] {$n} tries on this question remaining
    }
qinfo-tries_remaining_range = {$min} to {$max} tries remaining depending on the part - see Details
qinfo-regens_remaining = 
    { $n ->
        [one] You can get a similar question 1 more time
        *[other] You can get a similar question {$n} more times
    }

# Question
question-submit = Check answer
question-checkans = Check answer
question-saveans = Save answer
question-send = Submit answer
question-checking = Checking...
question-sending = Sending...
question-next = Next question
question-previous = Previous question
question-skip = Skip for now
question-try_again = Try again
question-opens_after_check = Question {$n} is still being checked. This question opens right after that.
question-opens_after_send = Your answer to question {$n} is still being sent. This question opens right after that.
question-uses_try = Each check uses 1 try. It turns in your answer.
question-unchecked_edit = This edit hasn’t been checked. Checking it uses 1 try.
question-go_to = Go to question {$n}
question-all_saved = Your work is saved, and there is nothing to turn in.
question-saved_some_open = This answer is saved. There is nothing to turn in at the end.
question-finish = See your results
question-submit_seqnext = Check part
question-send_seqnext = Submit part
question-checkans_seqnext = Check part
question-saveans_seqnext = Next part
question-submit_submitall = Check all parts
question-send_submitall = Submit all parts
question-checkans_submitall = Check all parts
question-saveans_submitall = Save all parts
question-withdrawn = This question was withdrawn by the teacher. You do not need to complete this question.
question-jump_to_answer = Show the answer
question-jump_warn = This uses up the tries you have left on this version of the question.
question-showwork = Show work here by typing it or attaching a file or picture
question-showwork_n = Work for question {$n}
question-uploadwork = Show work here by attaching a file or picture
question-prep-upload = Preparing upload...
question-uploading = Uploading...
question-intronext = To begin, navigate to a question using the selector or > Next button above.
question-firstq = First question

# Drill
drill-goal_time_maxcorrect = Do as many questions as possible in {$n} seconds.
drill-goal_count_time = Complete {$n} questions as quickly as possible.
drill-goal_count_correct_time = Complete {$n} questions correctly as quickly as possible.
drill-goal_count_correct_attempts = Complete {$n} questions correctly with as few errors as possible.
drill-goal_streak_time = Complete {$n} questions correctly in a row as quickly as possible.
drill-goal_streak_attempts = Complete {$n} questions correctly in a row with as few errors as possible.
drill-start = Start
drill-incorrect_tryagain = Incorrect. Try again.
drill-partial_tryagain = Partially incorrect. Try again.
drill-correct_next = Correct. Try the next question.
drill-incorrect_next = Incorrect, and out of tries. Try the next question.
drill-partial_next = Partially incorrect, and out of tries. Try the next question.
drill-outoftries = Out of tries. Review the answer below, then continue.
drill-next = Next question
drill-complete = Nice work!
drill-restart = Try again
drill-result_time_maxcorrect =
    { $correct ->
        [one] In {$n} seconds limit, 1 question correct.
        *[other] In {$n} seconds limit, {$correct} questions correct.
    }
drill-result_count_time =
    { $n ->
        [one] Attempted 1 question in {$time} seconds.
        *[other] Attempted {$n} questions in {$time} seconds.
    }
drill-result_count_correct_time =
    { $n ->
        [one] 1 question correct in {$time} seconds.
        *[other] {$n} questions correct in {$time} seconds.
    }
drill-result_count_correct_attempts =
    { $n ->
        [one] 1 question correct in {$attempts} attempts.
        *[other] {$n} questions correct in {$attempts} attempts.
    }
drill-result_streak_time =
    { $n ->
        [one] 1 question correct in a row in {$time} seconds.
        *[other] {$n} questions correct in a row in {$time} seconds.
    }
drill-result_streak_attempts =
    { $n ->
        [one] 1 question correct in a row in {$attempts} attempts.
        *[other] {$n} questions correct in a row in {$attempts} attempts.
    }
drill-progress_time_maxcorrect =
    { $count ->
        [one] Progress: 1 question correct.
        *[other] Progress: {$count} questions correct.
    }
drill-progress_count_time = Progress: {$count} of {$n} questions attempted.
drill-progress_count_correct = Progress: {$count} of {$n} questions answered correctly.
drill-progress_streak = Progress: Streak of {$count} out of {$n} correct in a row.
drill-best_correct = Personal best: {$n} correct
drill-best_time = Personal best: {$n} seconds
drill-best_attempts = Personal best: {$n} attempts
drill-history_title = Drill attempt history

# Header
header-score = Score: {$score}
header-practicescore = Practice score: {$score}
header-possible = 
    { $n ->
        [one] 1 point possible
        *[other] {$n} points possible
    }
header-answered = Answered: {$n} of {$tot}
header-to_retry = {$n} to try again
header-drills_completed = Drills completed: {$n} of {$tot}
header-assess_submit = Turn in
header-turn_in_quiz = Turn in quiz
header-turning_in = Turning in...
header-keep_working = Keep working
header-tries_left =
    { $n ->
        [one] 1 try left
        *[other] {$n} tries left
    }
header-tries_left_range = {$min} to {$max} tries left
header-review_progress = Review progress
header-see_all = See all questions
header-turn_in_early = Turn in early
header-n_done = {$n} of {$tot} done
header-n_answered = {$n} of {$tot} answered
header-ready_to_turn_in =
    { $tot ->
        [one] Answered. Ready to turn in.
        *[other] All {$tot} answered. Ready to turn in.
    }

# The line under an answer
answer-hint_number = Type a number. Decimals are OK.
answer-hint_whole = Type an integer with no decimal point.
answer-more = More about typing answers
answer-no_try = This didn’t use a try.
answer-kept = Your answer was saved.
answer-kept_quiz = Saved. You can change it until you turn it in.
answer-noanswer = Answer the question first.
answer-nochange = Change your answer first. No try was used.
answer-held = No try was used. Press again to send it as it is.
answer-slow = Slow connection. Keep this page open so your answer gets through.
answer-slow_checking = Slow connection. Still checking your answer. You can go on to another question. Keep this tab open.
answer-slow_sending = Slow connection. Still sending your answer. You can go on to another question. Keep this tab open.
answer-other_checking = Question {$n} is still being checked. What you enter here is saved after that.
answer-other_sending = Your answer to question {$n} is still being sent. What you enter here is saved after that.
answer-waited = { $n } seconds so far.
answer-slow_turn_in = Slow connection. Keep this page open so your answers get through.
answer-slow_save = Slow connection. Keep this page open. Your earlier answer is still being saved, and this one goes out right after it.
answer-slow_save_turn_in = Slow connection. Keep this page open. Your earlier answer is still being saved.

header-resources_header = Resources
header-pts = 
    { $n ->
        [one] 1 point
        *[other] {$n} points
    }
header-details = Details
header-tries_points = Tries and points
header-warn_unattempted = Some questions have no answer yet. Do you want to turn this in now?
header-withdrawn = Question withdrawn
header-use_mq = Use equation editor
header-enable_mq = Turn on math keyboard
header-disable_mq = Turn off math keyboard
header-work_save = Save progress
header-work_unsaved = Not saved yet
header-work_saved = Progress saved
header-math_keys = Math keyboard
header-work_save_avail = Save progress button available
header-work_saving = Saving...
header-confirm_assess_title = Turn in {$name}?
header-confirm_assess_submit = You can’t change your answers after you turn it in.
header-confirm_assess_all_answered =
    { $tot ->
        [one] You answered the question.
        *[other] You answered all {$tot} questions.
    } You can’t change your answers after you turn it in.
header-confirm_assess_unattempted_submit = 
    { $n ->
        [one] No answer yet for question {$list}.
        *[other] No answer yet for questions {$list}.
    } You can’t change your answers after you turn it in.
header-confirm_assess_nowork_submit = You have not added your work. You can’t add work after you turn it in.
header-preview_all = All questions, as the teacher sees them

# Resource
resource-sidebar = Open in a sidebar
resource-newtab = Open in a new tab

# Text
text-hide = Hide text
text-show = Show question text

# Single-session claim overlay
claim-lost-title = Assignment opened elsewhere
claim-lost-body = This assignment attempt has been opened in another browser or session, so it can no longer be used here. Anything you entered here after that point was not saved.
claim-offline-title = Connection lost
claim-offline-body = Your connection to the server has been interrupted. The questions are hidden until it is restored. Please check your internet connection; this page will continue automatically once you are back online.

# Errors
error-error = Error
error-invalid_password = The password you entered was invalid
error-invalid_aid = Invalid assignment ID
error-no_access = You must be a student, teacher, or tutor to access this assignment
error-teacher_only = You must be a teacher to access this feature
error-missing_param = Missing required parameter on API call
error-not_avail = The assignment is not currently available
error-not_ready = The assignment is not ready for this action
error-not_practice = The assignment is no longer in practice mode. Go back and open the assignment again.
error-timelimit_expired = The time limit is over
error-timesup_submitting = The time limit is over. Turning in now.
error-workafter_expired = The time for adding work is over
error-workafter_submitting = The time for adding work is over. Saving now.
error-out_of_regens = You can’t get another similar question
error-need_group = Cannot start the assignment until you have been added to a group
error-out_of_attempts = You have used all your assignment attempts
error-already_submitted = We already received a submission. No new changes were saved. Check what’s shown before trying again.
error-no_active_attempt = You do not have an active attempt
error-no_session = You have been signed out. Sign in again to go on.
error-lti_no_session = Your session expired. Please go back to your LMS and open the assignment again.
error-fast_regen = Try the problem before you get a similar question. Wait 5 seconds, then press it again.
error-attempt_in_use = This assignment is already open in another browser or device with this account. Close it there, or wait a few minutes and try again.
error-nochange = Your answers have not changed since you last sent them.
error-noserver = The site is not responding
error-parseerror = Server sent an invalid response
error-livepoll_wrongquestion = Submitted question is not the current question.
error-livepoll_notopen = This question is not open for submissions.
error-need_relaunch = Necessary information is missing. Please go back to your LMS and open the assignment again.
error-ytnotready = YouTube is not ready yet. Please be patient for a few seconds.
error-file_upload_error = Error uploading file
error-file_toolarge = Error uploading file - too large. Must be under 15MB
error-file_invalidtype = Error uploading file - invalid file type

# Confirm
confirm-ok = OK
confirm-cancel = Cancel
confirm-confirm = Confirm

# Score result
scoreresult-correct = Correct
scoreresult-incorrect = Not correct
scoreresult-not_yet = Not right yet
scoreresult-partial = Partially correct
scoreresult-retry = Retry this question
scoreresult-next = Next question
scoreresult-retryq = Change your answer, then try again.
scoreresult-trysimilar = Get a similar question
scoreresult-scorepts = {$score}
scoreresult-scorelast = Score on last try:
scoreresult-score_so_far = Score so far:
scoreresult-submitted = Question submitted.
scoreresult-see_details = See “Tries and points” for more.
scoreresult-manual_grade = Your teacher still needs to grade the written work in this question.
scoreresult-jumptoincorrect = Jump to first editable incorrect part
scoreresult-jumptoincorrectstart = Jump to start of first editable incorrect part
scoreresult-jumptolast = Jump to after last submitted part
scoreresult-allpartscorrect = All graded parts are correct.
scoreresult-onepartincorrect = At least one scored part is incorrect.

# Sequential Score results
seqresult-incorrect = One or more answers were incorrect
seqresult-continue = Continue working on this part
seqresult-next = Continue to the next part

# Summary
summary-progress_title = Progress for {$name}
summary-turned_in = Turned in
summary-nothing_to_turn_in = Your answers are saved as you go. There is nothing to turn in.
summary-all_answered = You answered every question. Your teacher can see your work, and there is nothing to turn in.
summary-right_count = { $tot ->
    [one] { $n ->
        [one] You got it right.
       *[other] You did not get it right this time.
    }
   *[other] You got { $n } of { $tot } questions right.
}
summary-no_total = Your work is turned in.
summary-teacher_has_it = Your teacher can see it.
summary-not_turned_in = Not turned in yet.
summary-all_saved =
    { $tot ->
        [one] Answered and saved. Not turned in yet.
        *[other] All {$tot} answered and saved. Not turned in yet.
    }
summary-saved_in_grades = Saved in your grades.
summary-nice_work = Nice work, {$name}.
summary-all_right =
    { $tot ->
        [one] You got it right.
        *[other] All {$tot} right.
    }
summary-each_score = Score for each question
summary-next_due = Next: {$name}
summary-viewwork_work = You can view your work in the gradebook.
summary-viewwork_work_after = You can view your work in the gradebook after the due date.
summary-viewwork_immediately = You can view your work and scores in the gradebook.
summary-viewwork_after_due = You can view your work and scores in the gradebook after the due date.
summary-viewwork_work_scores_after = You can view your work in the gradebook, and scores after the due date.
summary-viewwork_work_after_lp = You can view your work in the gradebook after the LatePass period.
summary-viewwork_after_lp = You can view your work and scores in the gradebook after the LatePass period.
summary-viewwork_never = { " " }
summary-score = Score
summary-recordedscore = Recorded score
summary-use_override = Teacher grade override is recorded
summary-retake_penalty = {$n}% retake penalty applied
summary-late_penalty = {$n}% late work penalty applied
summary-scorelist = Score list
summary-reshowquestions = Review questions
summary-new_excused = Based on your results in this assignment, the following assignments have been excused:

# Score list
scorelist-question = Question
scorelist-score = Score
scorelist-pts = {$score}
scorelist-unattempted = Unattempted

# Category list
catlist-category = Category
catlist-score = Score

# Previous attempts
prev-previous_attempts = Previous attempts
prev-scored_attempts = Scored attempts
prev-all_attempts = All attempts
prev-date = Date
prev-score = Score
prev-viewingb = Review your work

# Penalties
penalties-applied = Penalties/bonus applied
penalties-retry = Retry penalty
penalties-regen = Assignment retake penalty
penalties-trysimilar = Similar question penalty
penalties-late = Late work penalty
penalties-early = Early work bonus
penalties-overtime = Overtime penalty

# Question details
qdetails-question_details = Question details
qdetails-part = Part
qdetails-lasttry = Results on last try:
qdetails-score = Score
qdetails-try = Tries left
qdetails-penalties = Penalties
qdetails-category = Category
qdetails-gbscore = Recorded score
qdetails-bestpractice = Best practice score
qdetails-lastscore = Score on last try
qdetails-score_so_far = Score so far
qdetails-awaiting_grade = Not graded yet
qdetails-answered = Answered
qdetails-license = License
qdetails-extracredit = This question is extra credit

# Timer
timer-hrs = 
    { $n ->
        [one] hr
        *[other] hrs
    }
timer-min = 
    { $n ->
        [one] min
        *[other] mins
    }
timer-overtime = Overtime
timer-show = Show the time left
timer-sr-remaining = { $time } remaining

# Help
helps-help = Question help
helps-message_instructor = Message teacher
helps-ask_about_question = Ask your teacher about this question
helps-post_to_forum = Post to forum
helps-video = Video
helps-read = Read
helps-written_example = Written example

# Unload warnings
unload-alert = Alert
unload-unsubmitted_questions = You typed answers you have not sent yet. Do you want to leave?
unload-unsubmitted_assessment = You have not turned this in yet. Remember to come back and turn it in.
unload-unsubmitted_done_assessment = You answered every question, but you have not turned this in yet. Remember to come back and turn it in.
unload-unsubmitted_work = You have work you have not saved. If you leave now, it is lost. Do you want to leave?

# Pages
pages-next = Next page

# Print
print-print_version = Print version
print-print = Print
print-hide_text = Hide the text around questions
print-show_text = Show the text around questions
print-hide_qs = Hide questions
print-show_qs = Show questions

# Video cued
videocued-start = Play video
videocued-continue = Continue video to {$title}
videocued-skipto = Jump video to {$title}

# Live poll
livepoll-settings = LivePoll settings
livepoll-show_question_default = Show question on this screen when first selected
livepoll-show_results_live_default = Show results as they come in on this screen
livepoll-show_results_after = Show results on this screen after question is closed
livepoll-show_answers_after = Show correct answers automatically after question is closed
livepoll-use_timer = Use question timer
livepoll-seconds = seconds
livepoll-show_question = Show question on this screen
livepoll-show_results = Show results
livepoll-show_answers = Show correct answers
livepoll-stucnt = 
    { $n ->
        [0] No students
        [one] 1 student
        *[other] {$n} students
    }
livepoll-open_input = Open student input
livepoll-close_input = Close student input
livepoll-new_version = Generate a similar question
livepoll-waiting = Waiting for the teacher to start a question
livepoll-numresults = 
    { $n ->
        [one] 1 result received
        *[other] {$n} results received
    }
livepoll-answer = Answer
livepoll-frequency = Frequency

# LTI
lti-more = More
lti-userprefs = Preferences
lti-msgs = 
    { $n ->
        [0] Messages
        [one] Messages (1 new)
        *[other] Messages ({$n} new)
    }
lti-forum = 
    { $n ->
        [0] Forum
        [one] Forum (1 new)
        *[other] Forum ({$n} new)
    }
lti-use_latepass = Use LatePass

# Icons
icons-retake = Reattempts
icons-calendar = Date
icons-retry = Retries
icons-alert = Alert
icons-info = Info
icons-timer = Timer
icons-lock = Lock
icons-square-check = Check
icons-group = Group
icons-incorrect = Incorrect
icons-correct = Correct
icons-partial = Partially correct
icons-dot = Dot
icons-attempted = Attempted
icons-partattempted = Partially attempted
icons-unattempted = Unattempted
icons-print = Print
icons-left = Previous
icons-right = Next
icons-downarrow = Expand
icons-file = File
icons-close = Close
icons-message = Message
icons-forum = Forum
icons-video = Video
icons-eqned = Equation editor
icons-eqnedoff = Equation editor disabled
icons-more = More
icons-clipboard = Clipboard
icons-rubric = Rubric
icons-none = 

# Gradebook
gradebook-started = Started
gradebook-lastchange = Last change
gradebook-time_onscreen = 
    { $n ->
        [one] Total time questions were on-screen
        *[other] Total time questions were on-screen (all attempts)
    }
gradebook-time_on_version = Time spent on this version
gradebook-due = Due
gradebook-originally_due = Originally due
gradebook-make_exception = Give more time
gradebook-edit_exception = Change the time given
gradebook-attempt_n = Attempt {$n}
gradebook-version_n = Version {$n}
gradebook-scored_attempt = The attempt that counts
gradebook-practice_attempt = Practice attempt
gradebook-submitted = Submitted
gradebook-scored = scored
gradebook-score = Score
gradebook-not_started = Not started
gradebook-not_submitted = Not submitted
gradebook-best_on_question = The best version of each question counts
gradebook-keep_best = The best attempt counts
gradebook-keep_avg = The average of all attempts counts
gradebook-keep_last = The last attempt counts
gradebook-full_credit_parts = Full credit for all parts
gradebook-full_manual_parts = Full credit for the parts you grade
gradebook-full_credit = Full credit
gradebook-add_feedback = Add feedback
gradebook-feedback = Feedback
gradebook-feedback_for = Feedback for {$name}
gradebook-general_feedback = Overall feedback
gradebook-use_in_msg = Send a message about this question
gradebook-msg_student = Message student
gradebook-clear_hdr = Delete work
gradebook-clear_all = Delete all attempts
gradebook-clear_attempt = Delete this attempt
gradebook-clear_qwork = Delete work on question
gradebook-question_id = Question ID
gradebook-seed = Seed
gradebook-msg_owner = Message owner to report problems
gradebook-had_help = Had help available
gradebook-save = Save
gradebook-savenext = Save and next student
gradebook-return = Back to Gradebook
gradebook-back_grades = Back to your grades
gradebook-show_between = Show text between questions
gradebook-hide_between = Hide text between questions
gradebook-n_right = {$n} of {$total} right
gradebook-see_question = See question {$n}
gradebook-see_questions = See questions
gradebook-see_all = See all {$n}
gradebook-place_of = Student {$n} of {$total}
gradebook-with_work = with work
gradebook-previous = Previous
gradebook-next_short = Next
gradebook-student = student
gradebook-student_answer = Student’s answer:
gradebook-practice_question = Practice question {$n}
gradebook-show_question = Show question {$n}
gradebook-hide_question = Hide question {$n}
gradebook-your_answer = Your answer:
gradebook-no_answer = no answer
gradebook-not_in_yet = not turned in yet
gradebook-practice_again = Practice the whole assignment
gradebook-practice_note = Practice doesn’t change your grade.
gradebook-practice_review = Practice doesn’t change the student’s grade.
gradebook-try_again = Try again
gradebook-scores_changed = { $n ->
    [one] 1 score changed
   *[other] { $n } scores changed
}
gradebook-opening_next = Saved. Opening the next one.
gradebook-turned_in = turned in on time
gradebook-turned_in_late = turned in late, { $date }
gradebook-correct_answer = Correct answer:
gradebook-no_credit = No credit
gradebook-half_credit = Half credit
gradebook-position = {$done} of {$total} graded
gradebook-choose_student = Choose student
gradebook-all_graded = That was the last one waiting.
gradebook-score_so_far = {$score} so far
gradebook-look_again = To look at again ({$n})
gradebook-right_group = Right ({$n})
gradebook-assignment_feedback = Teacher feedback on this assignment
gradebook-question_feedback = Teacher feedback on question { $n }
gradebook-details = Dates and time spent
gradebook-enter_number = Enter a number. For 8 out of 10, type 8.
gradebook-above_maximum = Above full credit.
gradebook-not_graded = Not graded yet
gradebook-to_grade = To grade
gradebook-more_for = More for question { $n }
gradebook-graded_of = { $total ->
    [one] { $done } of 1 question graded.
   *[other] { $done } of { $total } questions graded.
}
gradebook-more = More about this work
gradebook-add_general = Feedback on the whole assignment
gradebook-back_waiting = Back to Grade work
gradebook-grade_next = Next: { $name }
gradebook-save_next = Save and next
gradebook-save_stay = Save and stay here
gradebook-still_to_grade = Still to grade
gradebook-give_score = Give a score first
gradebook-n_blank = { $n ->
   [one] 1 answer still needs a score
   *[other] { $n } answers still need a score
    }
gradebook-skip = Skip
gradebook-enter_action = Enter in score box: { $action }
gradebook-enter_saves = Enter in score box saves changes
gradebook-save_comment = In feedback, Ctrl or ⌘ + Enter saves without moving on
gradebook-feedback_score = If you save feedback with no score, this answer will be graded at { $n }.
gradebook-feedback_parts = Saving feedback marks the whole answer graded. Blank scores keep their current points.
gradebook-or_type = or type a score
gradebook-score_for = Score for question { $n }
gradebook-n_not_saved = { $n ->
   [one] 1 change not saved
   *[other] { $n } changes not saved
    }
gradebook-not_a_number = A score is not a number
gradebook-undo = Undo
gradebook-undo_ask = { $n ->
   [one] Undo this change? What you typed will be gone.
   *[other] Undo all { $n } changes? What you typed will be gone.
    }
gradebook-waited = { $n } seconds so far.
gradebook-retry_here = “Try again” soon
gradebook-retry_in = Retry in { $n } s if needed.
gradebook-retry_soon = If saving takes { $n } seconds, you can choose Try again.
gradebook-slow = Slow connection. Your score is kept on this page until it is saved.
gradebook-saving_score = { $n ->
   [one] Saving { $name }’s score
   *[other] Saving { $name }’s scores
    }
gradebook-saving_changes = Saving the changes for { $name }
gradebook-no_changes = No changes yet
gradebook-saved_was = Saved { $name }. Score in gradebook: { $score }.
gradebook-change_score = Change this score
gradebook-right = Right
gradebook-all_right = All { $n } right.
gradebook-wrong = Wrong
gradebook-partly = Partly right
gradebook-unanswered = Not answered
gradebook-answered = Answered
gradebook-not_turned_in = Not turned in
gradebook-leave_ask = Save your changes?
gradebook-leave_stay = Stay
gradebook-leave_drop = Leave without saving
gradebook-leave_saving = Still saving
gradebook-leave_saving_body = If you leave now, the score may not be saved.
gradebook-leave_wait = Keep waiting
gradebook-leave_anyway = Leave anyway
gradebook-leave_bad = A score is not a number
gradebook-leave_bad_body = It cannot be saved until it is.
gradebook-leave_fix = Stay and fix it
gradebook-next_student = Next student
gradebook-saved_score = Saved. Score in gradebook: { $score }
gradebook-out_of = of { $n }
gradebook-gb_score = Score in gradebook
gradebook-override = Override score
gradebook-overridden = overridden by the teacher
gradebook-assess_excused = This assignment has been excused.
gradebook-multi_ip = Opened from more than one internet address. That can be shared work, or just a change from wifi to mobile data.
gradebook-multi_ip_blocked = { $n } attempt(s) to open it from another session were blocked.
gradebook-unexcuse = Stop excusing it
gradebook-view_as_stu = View as student
gradebook-print = Print version
gradebook-filters = Filters and options
gradebook-hide = Hide
gradebook-hide_perfect = Full score before penalties
gradebook-hide_100 = Full score after penalties
gradebook-hide_nonzero = Part of the points before penalties
gradebook-hide_zero = Score of 0
gradebook-hide_fb = Questions with feedback
gradebook-hide_nowork = Questions without shown work
gradebook-hide_unans = Questions not answered
gradebook-quick_grade = Quick grade
gradebook-saving = Saving…
gradebook-saved = Saved
gradebook-save_fail = Not saved. Check your connection, then try again.
gradebook-clear_completely_msg = Delete all attempts, as if the student never started. If they start again, they get new versions of all questions.
gradebook-clear_all_work_msg = Delete all of the student’s work, but keep the last version of each question.
gradebook-clear_attempt_regen_msg = Delete this attempt. If the student tries again, they get new versions of all questions.
gradebook-clear_attempt_msg = Delete the work on this attempt. The student can do it again with the same questions.
gradebook-clear_qver_regen_msg = Delete this version of the question.
gradebook-clear_qver_regen_msg2 = Delete the student’s work on this version, and make a new version of the question.
gradebook-clear_qver_msg = Delete the student’s work on this version of the question, but keep the version.
gradebook-clear_warning = This deletes the student’s work for good. You can’t undo it.
gradebook-unsaved_warn = Switching attempts will discard all unsaved changes for this student.
gradebook-unsaved_question = Switching versions will discard unsaved changes to this question. Your other edits will stay.
gradebook-discard_switch = Discard and switch
gradebook-switch_retry = Your last save may have reached the gradebook. Save again to confirm your changes before switching.
gradebook-switch_fix = Your last save may have reached the gradebook. Correct the invalid score and save again before switching.
gradebook-unsubmitted = This attempt has not been turned in.
gradebook-show_tries = Show all tries
gradebook-show_penalties = Show penalties
gradebook-show_autosaves = Show answers not turned in
gradebook-all_tries = All tries
gradebook-part_n = Part {$n}
gradebook-try_n = Try {$n}
gradebook-autosaves = Answers not turned in
gradebook-autosave_info = The student entered these answers but has not turned them in, so they do not count yet.
gradebook-autosave_byassess = They get a score when the attempt is turned in.
gradebook-has_autosaves = This student has answers that are not turned in, so they have no score.
gradebook-score_autosaves = Score them now
gradebook-view_edit = See or edit the question
gradebook-show_all_ans = Show all answers
gradebook-show_all_work = Show all work
gradebook-no_versions = There is no attempt to look at yet.
gradebook-minutes = minutes
gradebook-avail_never = Your teacher has hidden this grade.
gradebook-avail_manual = Your teacher has not released this grade yet.
gradebook-avail_after_take = You will see this after you turn in an attempt.
gradebook-avail_after_due = You will see this after the due date.
gradebook-avail_after_lp = You will see this once LatePasses can no longer be used.
gradebook-latepass_blocked_practice = The student can’t use a LatePass, because they opened this assignment for practice.
gradebook-latepass_blocked_gb = The student can’t use a LatePass, because they opened this assignment from their grades.
gradebook-latepass_blocked_lpcutoff = The student can’t use a LatePass, because the last day to use one has passed.
gradebook-latepass_blocked_courseend = The student can’t use a LatePass, because the class has ended.
gradebook-latepass_blocked_pastdue = The student can’t use a LatePass, because this assignment takes them only before its due date.
gradebook-latepass_blocked_toolate = The student can’t use a LatePass, because it is too long past the due date.
gradebook-latepass_blocked_toofew = The student does not have enough LatePasses.
gradebook-clear_latepass_block = Let them use a LatePass
gradebook-showwork = Show work
gradebook-hidework = Hide work
gradebook-nowork = No work added
gradebook-workon = Students can show their work
gradebook-show_excused = Show what this excused
gradebook-hide_excused = Hide what this excused
gradebook-excused_list = This score excused the student from:
gradebook-show_endmsg = Show the closing message
gradebook-hide_endmsg = Hide the closing message
gradebook-has_timeext = Has a {$n} minute time limit extension available
gradebook-used_timeext = Used a {$n} minute time limit extension
gradebook-attemptext = More attempts given: {$n}
gradebook-preview_files = Show all files
gradebook-introtexts = Text before and between questions
gradebook-floating_scoreboxes = Keep the score boxes in view
gradebook-sidebyside = Question and work side by side
gradebook-no_edit = This page is view only. You can’t change answers here.
gradebook-activitylog = Activity log
gradebook-nextq = Next question
gradebook-prevq = Previous question
gradebook-oneatatime = One question at a time
gradebook-a11yalt = Accessible alternative
gradebook-set_as_last = Make this the last attempt
gradebook-save_before_clear = Save your changes before deleting work.
gradebook-confirm_delete = Delete work
gradebook-save_before_move = Save your changes before moving this attempt.
gradebook-order_unknown = The connection was interrupted. Reload the attempts to see which one counts before grading.
gradebook-refresh_attempts = Reload attempts
gradebook-setaslast_warn = This makes it the last attempt, so it is the one that counts.
gradebook-manualstatus0 = The student can’t see this grade yet
gradebook-manualbutton0 = Release grade
gradebook-manualstatus1 = The student can see this grade
gradebook-manualbutton1 = Hide the grade again
gradebook-release_on_save = Show the student this grade once it is saved
gradebook-attempt_score = Score on this attempt
gradebook-scoredirty = Changes not saved are not in it

# Work
work-add = Add work
work-hide = Hide work entry
work-noquestions = No questions require work
work-save = Save work
work-duein = Add your work by {$date}
work-save_continue = Save work and continue
work-add_prev = You can still show or attach work for the previous attempt
work-remove = Are you sure you want to remove this file?
work-all = Add work here for all questions
work-gbtitle = Work

# Regions
regions-questions = Questions and text
regions-q_and_vid = Video and questions
regions-pagenav = Page navigation
regions-qnav = Question navigation
regions-qvidnav = Video and question navigation
regions-aheader = Assignment info

# Links
links-settings = Settings
links-questions = Questions

# LatePass reasons
latepass-reason0 = LatePasses are not enabled.
latepass-reason2 = LatePasses cannot be used because it is past the LatePass cutoff time.
latepass-reason3 = LatePasses cannot be used because this assignment is due on or after the day the class ends.
latepass-reason4 = LatePasses had to be used before the due date.
latepass-reason5 = It is too long past the due date to open this again with LatePasses.
latepass-reason6 = You do not have enough LatePasses to open this assignment again.
latepass-reason7 = LatePasses cannot be used because you opened this assignment for practice.
latepass-reason8 = LatePasses cannot be used because you opened this assignment from your grades.
latepass-reason9 = LatePasses cannot be used because you are out of attempts.
latepass-reason10 = LatePasses cannot be used because the late penalty is already 100% or more.
