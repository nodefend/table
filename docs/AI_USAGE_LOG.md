# AI Usage Log

Source for the AI Usage Log in the report Appendix (Guidelines v2.0, Sections II.4 and VI). It records what actually happened, including mistakes made by the AI. Prompts were written in Vietnamese and are summarized in English; short original quotations are kept in italics.

## Scope of this log

- **Covered:** TV2's work (Staff Flow, shared foundation, test suite, benchmark core and long polling, documentation) done with **Claude Code** (Anthropic; model Claude Opus 5.5 in the sessions of 30 Nov. and 1 Dec., Claude Sonnet 5.5 on 2 Dec.), mainly on 30 Nov. to 2 Dec. 2026.
- **How it was used:** the AI read the repository, proposed plans, wrote most of the code, tests and documents listed below, ran the tests and reported the results. The student set requirements and constraints, approved or rejected plans, reported problems, decided trade-offs, and made every commit and push.
- **Not covered, to be completed by the members:**
  - AI tools used before 30 Nov. 2026 (commits from 24 to 29 Nov.), if any: `[TV2 to fill in, or state "none"]`
  - Other tools used by TV2: `[TV2 to fill in, or state "none"]`
  - All of TV1's AI usage: `[TV1 to fill in]`

In the last column, **AI** marks checks run by the AI and **Student** marks actions by the student that appear in the working sessions. Whether a student has read and understood a piece of code cannot be established by this log; see the sign-off table at the end.

## Log

| AI Tool Used | Task / Module Assisted | Summary of Prompt / Query | How the Group Verified, Corrected, or Improved the Output |
|---|---|---|---|
| Claude Code | Compatibility with XAMPP MariaDB, page security, shared foundation (`5b662d3`, `136fc3d`) | Analyse the Staff Flow without editing anything, then fix the agreed items after approval. *"cho phép làm B1–B2"* | **AI:** replaced `FOR SHARE` with `LOCK IN SHARE MODE`, which MariaDB 10.4 accepts, and tested on Apache. **Student:** questioned an Apache Alias with a hard-coded path, because it would not work on the lecturer's machine; `.htaccess` was added. **Student:** observed 404 for `/.env` where the AI had predicted 403; 404 is correct for the Alias setup, so the explanation was corrected |
| Claude Code | Git workflow for shared files | Show how to push the shared foundation to GitHub without `CLAUDE.md` | **Student** corrected the AI's instruction to push shared files to `staff-flow`: *"nền tảng dùng chung nên push lên main chứ sao lại push lên staff-flow"*. The commits were split. The AI's `git add` command also committed a `.pyc` file (`6635adc`); it was removed in `8374eea` and ignored in `29e981e` |
| Claude Code | Live Notification and navigation (`d421bbf`), query validation (`8065846`), test runner (`6635adc`) | Complete B4, B5, B3 and B7; tests must run with one command | **AI:** ran the API and headless Chrome tests on a separate test database. Several first failures were defects of the test scripts (race when reading a card, `[]` sent instead of `{}`) and were fixed there |
| Claude Code | Responsive defect of the notification panel (`8374eea`) | Fix the overflow found on a phone-sized screen | **AI** had first described the problem too mildly as "close to the edge". A test was written first and failed at 390 px (page width 453 px), then the CSS was fixed |
| Claude Code | Benchmark protocol | Survey and plan only. *"Không tạo số liệu đo giả."* Read TV1's code directly from `origin/customer-flow` | Three proposals by the AI were wrong and were corrected in the protocol: using different snapshot endpoints for Fetch and long polling, using `transferSize` as the payload, and counting two instead of three queries per server loop. The benchmark scenario was also changed, because `cleaning → available` cannot be repeated without creating a new reservation |
| Claude Code | Benchmark core and long polling page (`ca31de7`) | Implement TV2's part, do not touch TV1's code, do not run the official measurement | **AI:** broke the code on purpose in nine places and all nine were detected. Testing and review found two defects in the AI's own code: requests in a window were counted by start time, which favoured long polling, and the control page told the operator when the table had changed. Both were fixed. Official measurement stays locked in configuration |
| Claude Code | Session end in all tabs and missing notifications (`d9b0cf4`, `dd2a0b0`) | Handle customer data remaining visible in another tab after logout; notifications must be neither lost nor repeated; no workaround just for the demo | **AI:** ran the new tests on the previous code first: 15 of 73 failed, and one page had received only 3 of 14 notifications. After the fix all passed on Apache and MariaDB. One deliberate break was caught by only one case, which exposed a weak test; a case was added. **Student:** decided to accept notifications of one's own actions instead of changing the API contract |
| Claude Code | Edge cases, rollback, XSS and concurrency tests (`ecd3119`) | Complete A3 after A1–A2 were approved | **AI:** made requests compete for real by holding a row lock until InnoDB reported that they were waiting. The first version polled `INNODB_TRX` too often and never saw the waiting requests; the interval was corrected. 22 deliberate breaks of the backend were all detected, and six consecutive runs passed. One full run was discarded because the computer had gone to sleep |
| Claude Code | Cursor after database re-import, focus, default date, contrast (`6fa87b6`) | Complete A4 quickly with focused tests; *"Không sử dụng Database chính để kiểm thử U5"* | **AI:** new cases failed on the previous code (16 of 24) and passed afterwards. A temporary script of the AI inserted one row into the local `tableflow_test` database instead of the isolated one; the row was identified and deleted, and later scripts verify the port and data directory before writing |
| Claude Code | Request counting in the benchmark core (D1–D5, **not committed, waiting for TV1**) | Cache must not be counted as transferred data; HAR is the main source; keep the public interface | **AI:** compared Resource Timing with DevTools and confirmed that cached files and 304 responses were counted as full transfers, which penalised Reload. The first fix was itself wrong (long polling counted requests from before the sample); a test caught it. **Student:** required that the `+300` rule of `transferSize` is not treated as a byte measurement, and that the new CSV columns wait for TV1's confirmation |
| Claude Code | README, literature review and this log (A5) | Write from the real process; *"Không bịa số liệu, tài liệu tham khảo, prompt AI hoặc thông tin thành viên"* | **AI:** opened the sources before citing them, marked the one paper of which only the abstract was read, and did not cite two papers that could not be opened. **Student:** `[to confirm each quotation and reference]` |
| Claude Code (Claude Sonnet 5.5) | Two remaining business defects: notifications lost when switching Staff pages (U1) and HTTP 500 instead of 503 when the database connection is lost (B1); branch `fix/staff-cursor-db-unavailable`, **not committed** | Check on the newest `origin/main` whether both defects still exist, propose the smallest fix and do not edit `api.js` alone because it is shared; later, after TV1 agreed, apply the two patches, test and update the documents. *"Không tự ý sửa api.js vì đây là file dùng chung"* | **AI:** reproduced both on `4e96e60` instead of assuming: U1 on real Chrome by holding the new page's first event request while an event was created (three events lost), B1 on 18 endpoints with a closed database port (18 of 18 returned 500) and with the connection killed during a Long Polling wait. Did not map every `PDOException` to 503, because existing tests deliberately cause SQL errors and expect 500. Wrote two re-runnable tests (`tests/staff/u1_cursor_regression.py`, `tests/staff/b1_db_unavailable.php`); on the old code U1 gives 22 PASS and 10 FAIL, on the fixed code 32/32, and B1 gives 71/71. Regression on the fixed tree: Staff API 306/306, Staff browser 97/97, benchmark 42/42, a throw-away Customer script 49/49. **Student:** required the check on the latest code, forbade changes to shared files without TV1's agreement, and approved the patches only after TV1 agreed. **Not tested:** MySQL 8, Firefox, Safari, TV1's Customer login and cart (not on `main`), an exception thrown inside the notification store itself |

## Example prompts and follow-up

**Example 1: a constraint that changed the result.** The student asked for a benchmark plan with the conditions *"Không thay đổi trực tiếp Database để giả lập một sự kiện nếu thao tác đó bỏ qua cơ chế ghi change_events"*. Because of this condition the AI could not simply reset the table with an UPDATE statement, and the scenario was changed to a status change that the Staff API can reverse (`available ↔ out_of_service`).

**Example 2: a test that passed for the wrong reason.** For A2 the student required *"Chỉ đánh dấu PASS khi thực sự kiểm thử thành công"*. The AI ran the new tests against the old code and then against deliberately broken code. One case passed although the page was not being cleared, because the list had already been emptied by a filter change. A new case that keeps the data on screen during logout was added.

**Example 3: an AI answer rejected by the student.** The AI recommended pushing shared files to the feature branch. The student pointed out that the shared foundation belongs to `main`, and the work was split into separate commits.

## Known errors of the AI in this project

- A wrong diagnosis that XAMPP had to be reinstalled, made after checking drive C only, while the working installation is on drive D.
- The statement "the report table has been updated" when no file had been changed; corrected later.
- Wrong predictions and proposals listed in the table above (403 for `/.env`, push target, snapshot endpoints, payload definition, query count).
- Defects introduced by the AI's own code and found by tests: window counting, operator hint in B2, measurement interval of long polling.
- One unintended row in a local test database, deleted afterwards. The main database was not affected.
- In the U1/B1 tests (2 Dec.): the AI first expected 404 where the API correctly returns 403 for an unavailable branch (the test expectation was wrong, the code was not changed); assumed an Admin page already had a branch selected (it has none by default); and the first browser run showed 1 failure because the XSS seed that `run.php` inserts was missing from the AI's own run (rerun with the seed: 97/97).

## Verification status

See the table "Trạng thái kiểm thử" in the [README](../README.md). No official benchmark result exists at the time of writing.

## Sign-off

Each member fills in only what they have personally read, can explain and can modify without AI.

| Member | Module | Read and understood | Modified without AI | Date |
|---|---|---|---|---|
| TV2 `[name / student ID]` | Authentication, session, CSRF | ☐ | ☐ | |
| TV2 | Tables, reservations, orders: transactions and locking | ☐ | ☐ | |
| TV2 | Long polling, notifications, session end in all tabs | ☐ | ☐ | |
| TV2 | Benchmark core, control page, long polling page | ☐ | ☐ | |
| TV2 | Test suite | ☐ | ☐ | |
| TV1 `[name / student ID]` | `[TV1 to fill in]` | ☐ | ☐ | |
