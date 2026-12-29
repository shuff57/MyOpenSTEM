# Edit an assignment draft

Open **Assessment studio → Build assignment**. Choose **Write a question** for a blank question or **Templates & figures** for a starting point. **More** holds the worksheet import, AI creation and question library.

## Find, edit and rearrange

- On a laptop, use **Find by number or words** above the question list. On a phone, open **Questions** first. A title, words from a prompt, a part’s wording or a position such as `#5` can locate a question. Press Enter to open a match. The arrow keys, Home and End also navigate the list.
- Choosing a question moves focus to its prompt. The arrows next to the position move between questions. Choose **Edit all on one page** to scan the whole draft. Imported drafts and figure activities can start in this view so their review information stays together.
- Use **Move up** or **Move down** under a question or part. For a longer draft, choose **Move to…** under a question or **Move question** in the list. Enter the new position, check which questions will come before and after it, then choose **Move question**. The list also supports dragging.
- **Undo** and **Redo** work on changes within this tab, including moves and removals. After a move, Ctrl+Z or Command+Z undoes it and Ctrl+Shift+Z or Command+Shift+Z redoes it. While typing, these shortcuts edit the text in that field. The draft retains up to 40 changes, fewer for large drafts. Opening a fresh copy starts a new history. A reload cannot bring back a local file selected for cropping.

## Check what students see

Select an expression in a prompt and choose **Insert math**, or use the button first and type between the two backticks. For example, typing `` `x^2` `` shows a squared variable in the preview.

Choose **Preview as student** (**Preview** on a phone). For a plain picture, choose **Zoom in**, pan with a swipe or the arrow keys and choose **Fit figure** to see the whole picture again. Open **Image description for screen readers** to check that the description matches the drawing and gives no extra hints. **Back to editing** or Escape returns you to the editor. Answers entered in this preview are temporary.

Use **Check draft** for the whole draft. A problem takes you to the affected question. **Next issue** visits other questions with problems. After an edit, check again. **Review questions** opens all the checked renderings and lets you go straight back to a question.

## Save and recover

The editor saves changes automatically after a short pause. You can switch questions or Studio sections while it saves. **Save draft** or Ctrl+S (Command+S on Mac) also checks the draft. **Saved** confirms storage. A saved draft can still need corrections. **Add checked draft to assignment** is a separate action.

| What you see | What to do |
| --- | --- |
| **Not saved** after an interruption | Keep the tab open. Check your connection and use **Try again**. Wait for **Saved** before leaving. |
| Another tab saved a different version | Choose **Review changes**. If one tab changed the draft title and the other changed a question, you can choose **Save both changes**. This checks the saved revision again and starts a new undo history. |
| Both tabs changed only the same prompt | If the editor can identify one question unambiguously, compare **My wording** and **Saved wording**. Select one, then choose **Save selected wording**. The new history starts with the other wording so you can use **Undo** to recover it in this tab. A reload clears this history. **Keep editing here** leaves both versions as they are. |
| Both tabs changed the question list and no choice is offered | Open the saved draft in a new tab. Copy over the edits you want to keep and confirm they saved there before closing the original tab. The editor treats question order, parts and source checks as one unit. |
| The server already received your changes | **Continue with saved copy** uses that version without another write. |
| The draft could not be opened | Check the connection and choose **Reload draft**. Editing stays unavailable until the draft loads. |

## Local regression tests

With PHP 8.4, Node and the Python Playwright package with Chromium installed, run these from the repository root.

```sh
node tests/stemstudio_review.mjs
PHP_BIN=php python3 -B tests/stemstudio_draft_integrity.py
PHP_BIN=php python3 -B tests/stemstudio_editing.py
```

The browser tests render the PHP template and use the actual modules with intercepted requests and synthetic fixtures. They require no configured site, accounts, database or AI provider. The save tests hold requests, simulate a competing revision and verify the warning before leaving. The editing tests exercise keyboard and touch navigation, math and image previews, focus, order, delayed responses, validation, recovery and the 100-question limit.

For checks against the real renderer, use a separate disposable installation with fictional data. Follow the [UI seed guide](../tests/ui_seed/README.md) for fixture behavior. The reset script replaces its database. Keep the test stack, credentials, snapshot and port separate from every other installation. Compare laptop and phone at the same question, order and save state. Verify persistence by reopening the draft. Leave the assignment unchanged.
