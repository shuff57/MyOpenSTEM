# Teacher and student walkthrough

The usability changes and onboarding tours were first verified in the dev build. The live hidden-assessment grading fix shipped separately in `81beb46a6`.

## Phase 1 · Sign-in, account setup, and course navigation

| Walkthrough | What changed or was verified |
| --- | --- |
| Sign-in, create a student account, educator request, password reset, find a username | Reviewed at phone width. Account recovery explains what the buttons send and gives a direct return to sign-in. Signup names the account type and supports password managers. Educator requests were opened without submitting one. |
| My courses and Join a course | The dashboard gives students a visible Join a course action and places account settings, messages, and help in named navigation. The empty-state tour explains where to find the Course ID and key. |
| Course page, course switching, student view, course map | My courses returns to the dashboard. Switch course opens the class picker. Teacher view and Student view have visible names and indicate the current view. The fictional Student view showed the available assignment and omitted the hidden drafts. |
| Answer entry help | Sections link to example tables. Math images have spoken alternatives, and table headers identify typed entries and results. |

## Phase 2 · Teacher workflows

| Walkthrough | What changed or was verified |
| --- | --- |
| Add assessment, edit settings, write an item, browse questions | Created a hidden draft in dev, wrote a numeric question, then added a question from the library. The library picker opens directly, and the question menu shows License and attribution before adding. Advanced availability has a separate entry on the create form. |
| Assessment Studio, saved references, worksheets | Selected Integrated Math 1 from its saved course entry and verified focus moved to the section picker. Loaded a worksheet from assessment questions, edited and saved its title, and reopened it in the Worksheet tab. DOCX and verSHion actions were available after loading. |
| Gradebook, submissions, roster, reports | Opened assessment grades and reached the AI review and item analysis links. Opened Search submissions and its empty state. Verified roster action disclosures and the grouped reports directory. |
| Calendar, course map, secondary setup pages | Calendar paging kept a single set of controls. The event editor stacked its fields at phone width, and Add another event focused the new date field. Opened course settings, course map, gradebook settings, offline grading, groups, outcomes, rubrics, and date tools for layout checks. |

## Phase 3 · Student workflows

The fictional student opened an assignment, earned 2/2 on a numeric answer, used the keyboard to advance, and submitted a multipart answer. The player identified the written part as awaiting instructor grading, and Review progress put focus on the summary. Back to course returned without a warning after saved work. A genuine unsaved answer still triggered a warning. The student reached Calendar, Gradebook, Forums, and the message folders. New message and Cancel returned to the inbox. The test also checked the hidden assignment’s closed state and the question menu at 390 and 320 pixels.

## Phase 4 · Onboarding

Getting started on My courses introduces the account’s next action. Course tour walks teachers through creating a hidden draft, checking Student view, and finding work to grade. For students, it covers opening assignments, finding due dates, and reviewing grades. Course tools disabled by the instructor are omitted from the student tour. Tours open on request and remain available for replay. The same directions are available as text alongside the clips.

The short, silent videos were recorded in a local fictional course and follow the shCode What’s New format.

| Clip | Demonstrates |
| --- | --- |
| [Create a hidden draft](../onboarding/teacher-hidden-draft.mp4) | Open Add assessment, name the assignment, and reach the hidden question builder. |
| [Switch to Student view](../onboarding/teacher-student-view.mp4) | Enter Student view and return to Teacher view. |
| [Join a course](../onboarding/student-join-course.mp4) | Find Join a course and locate the Course ID and enrollment key fields. |
| [Open an assignment](../onboarding/student-open-assignment.mp4) | Open an assignment, read the instructions, and resume to a question. |

## Live pilot grading

Claude Sonnet 5.5 suggested 2/3 on a fictional written response while its assessment was hidden. I edited the feedback and applied the suggestion to the teacher’s preview. The score and feedback were saved on the teacher’s preview record. A separate fictional student saw the closed state. The pilot’s 95 Studio checks passed, and the temporary live records were removed.

## Coverage limits

The walkthrough covered the main pilot journeys and included entry-page checks for secondary tools. Full interaction coverage remains open for older assessment engines, optional LTI and proctoring configurations, uncommon import and bulk-change actions, and populated submission search in the dev fixture. Account email delivery and LeftHandDev sign-in were outside this run. No invitations were sent.
