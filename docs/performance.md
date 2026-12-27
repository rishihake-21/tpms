# TPMS performance report

27 December 2026, Laravel 12.69.3, PHP 8.5.12 CLI, PostgreSQL 18 on Windows

The biggest improvement was in the coordinator verification queue. For 2,000 students and five closing drives, the median fell from 11.07 seconds to 557 milliseconds. That saves roughly 10.5 seconds per queue load in this test. The email worker still spends the most time per measured batch after the changes, even with delivery excluded.

## Measured changes

These times cover one invocation of each workload. The email row covers 200 jobs in sequence. SQL counts are Laravel query events per invocation. Each time is the median of ten observations rounded to the nearest millisecond. Percentages use the unrounded medians.

| Workload | Before (ms) | After (ms) | Time saved | SQL before | SQL after |
|---|---:|---:|---:|---:|---:|
| Coordinator queue, 5 drives | 11,066 | 557 | 95.0% | 221 | 60 |
| Uncached TPO summary, 2,000 students | 1,042 | 322 | 69.1% | 30 | 30 |
| Drive publication, 2,000 students | 1,396 | 654 | 53.2% | 34 | 34 |
| Publication email worker, 200 jobs | 2,309 | 1,395 | 39.6% | 1,400 | 600 |

## What the four flamegraphs showed

The supplied SVGs are aggregate stack profiles. A frame’s width measures the share of captured samples that included the function. Parent and child frames overlap. The percentages below cannot be added to infer total runtime. The sample totals describe the supplied captures. The table above comes from separate local measurements.

### Coordinator queue

In `tpms-flamegraph-coordinator-queue.svg` (19,071 samples), `VerificationPriority::forDepartment` accounted for 96.7%, including 39.4% in batch eligibility and 22.7% in academic blocker selection. Previously each drive triggered another pass over the same department, and verified records were read twice.

[VerificationPriority](../app/Services/Coordinator/VerificationPriority.php) now groups drives by graduation year and loads a cohort of up to 300 students once. It fetches pending record keys, pending primary resumes and existing applications in batches. A matching verified version disqualifies a pending revision from priority. The earliest relevant deadline wins separately for each item. When all items have a deadline, evaluation stops. Students who applied to one drive can still qualify for another.

### TPO eligibility summary

In `tpms-flamegraph-after.svg` (5,087 samples), the existing eligibility patch was already present. Batch evaluation still accounted for 75.9% of samples. Academic snapshots accounted for 19.4% and rule checks 18.0%. This file is an input to this work, not a new capture of the optimised code.

[VerifiedAcademicProfileService](../app/Services/VerifiedAcademicProfileService.php) now reads only the verified fields needed for each batch, skips converting every academic row to an Eloquent model, and computes the latest semester, average fallback, missing results and backlog totals in one pass over the records. [EligibilityEngine](../app/Services/EligibilityEngine.php) reuses snapshots, active offers and policy within a cohort. [DriveCriteria](../app/Support/DriveCriteria.php) reads common drive values once per batch. The [summary controller](../app/Http/Controllers/Tpo/DriveEligibilityController.php) also limits the student columns it reads. The SQL count stayed constant while the amount of PHP work fell.

### New drive publication

In `tpms-flamegraph-new-drive.svg` (3,548 samples), eligibility evaluation accounted for 63.4% and notification insertion and mail queueing for 17.7%. The publication job benefits from the same batch optimisation. The benchmark still requires 2,000 in-app notices and 2,000 database jobs after each run. Existing duplicate protection and the distinction between eligible and verification-pending students are preserved.

### Email worker

In `tpms-flamegraph-email-worker.svg` (3,759 samples), relevance checks accounted for 70.3%. Target department resolution alone accounted for 26.9%. [SendStudentNoticeMail](../app/Jobs/SendStudentNoticeMail.php) now reads the notice and its active, verified student in one query. [StudentReminders](../app/Services/StudentReminders.php) checks the open drive and active employer together. The final query tests the current targeting, opt-out, profile lock and application status without loading the full student for a publication email. Legacy drives retain branch-to-department mapping. Full eligibility checks still run for deadline reminders.

This reduced the measured modern publication path from seven queries per message to three. No recipient or eligibility data is cached across jobs. Mail rendering, network delivery, queue polling, retries, deadline reminders and interview emails are outside this timing.

## Test design and limits

- Baseline application code came from commit `ab6f26b`. The first baseline ran before editing. A repeat used the archived application classes from that commit with the same harness. Each of the two passes per version included one warm-up and five measured runs per task. The second optimised pass also included a lateral-entry edge-case fix that the regular cohort does not exercise.
- The [benchmark](../tests/Performance/PlacementWorkloadsTest.php) uses isolated PostgreSQL test data, a frozen clock, a database queue and fake mail. It seeds 2,000 regular semester-five students in one department, 12,000 academic records, 2,000 pending primary resumes and five drives closing within 50 hours. Half the students await Class 10 verification. The workload expects 1,000 eligible, 1,000 pending and zero ineligible students.
- All five drives use the same criteria, so the first drive resolves every priority in this fixture. That favours early exit. With mixed restrictions or prior applications, the queue may need to check all five. The tests also exercise later deadlines, withdrawn applications, lateral entry, revisions and changing account access.
- The TPO path bypasses its result cache. Publication writes real rows inside a rolled-back transaction. The email test calls each job handler in-process. SQL counts exclude transaction control and setup. No live student data or external email service was used.
- Wall times varied, particularly in the second baseline email run. The ten-run ranges follow. Treat these as local comparisons, not production latency guarantees. There was no concurrency test.

| Workload | Before range (ms) | After range (ms) |
|---|---:|---:|
| Coordinator queue | 10,174–14,612 | 531–635 |
| TPO summary | 868–1,738 | 311–353 |
| Drive publication | 1,263–2,023 | 638–698 |
| Email worker | 1,722–5,024 | 1,149–1,490 |

## Verification

The regular suite passed all 160 tests with 1,508 assertions. The separate benchmark passed 53 assertions per invocation. The optimised queue made the same number of queries for one and four drives in the mixed-eligibility regression test. The modern publication worker stayed within three queries, and the test confirmed that a changed target department, disabled account or elapsed deadline suppresses delivery.

## Repeat the measurement

Use an empty, migrated PostgreSQL test database and a dedicated testing environment. Confirm the effective database connection before running PHPUnit. The benchmark uses transactions and checks that the student, job and notification tables are empty. It is excluded from the standard suite so routine tests do not pay for repeated profiling.

```sh
php vendor/bin/phpunit --no-progress tests/Performance/PlacementWorkloadsTest.php
php vendor/bin/phpunit --no-progress
```

Run the same harness and dependencies on both revisions. For a deployment check, measure the 95th percentile of real queue requests with different drive rules and departments, and record mail queue wait and delivery separately. Keep the [functional and query-count tests](../tests/Feature/PlacementPerformanceTest.php) in the regular suite.
