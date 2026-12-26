# Small additions: plan

**Spec:** `docs/superpowers/specs/2026-12-26-small-additions-design.md`. Built in this session, tests first, one commit per task, full suite at the end.

**Constraints:** one new table, no change to existing ones; payloads are explicit lists; emails go out after the response and never block; plain words on screen.

**Review focus:** slots counted twice; another office deciding; two staff deciding at once; an email for an old record; somebody else's registration.

| #   | Task                                                          | Main files                                                                                                                                 | Test                                  |
| --- | ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------- |
| 1   | Browser protection                                            | `Middleware/SecurityHeaders`, `bootstrap/app.php`                                                                                          | `SecurityHeadersTest`                 |
| 2   | PRIME-HRM at 80% in Collections, its export and the home page | `Training::amountDue(float $fee, int $people, int $discounted): float`, both controllers                                                   | `HrdOfficeToolsTest`, `DashboardTest` |
| 3   | Payment emails, and a reason for deleting a receipt           | `Mail/ParticipantUpdate` (`sendLater()`), `ParticipantService`                                                                             | `ParticipantUpdateMailTest`           |
| 4   | Withdrawals                                                   | table `withdrawal_requests`, `WithdrawalRequest`, `WithdrawalService` (`canRequest`, `request`, `decide`), `ParticipantService` slot rules | `WithdrawalTest`                      |
| 5   | Activity log                                                  | `ActivityLogController`, `pages/ActivityLog.vue`, menu, home page link                                                                     | `ActivityLogTest`                     |

Decisions the spec leaves open:

- `withdrawal_requests.slot_returned` says whether the slot is back with the training. Delete and transfer skip a returned slot; going back to Paid, Pending or Promissory Note takes one again and clears it.
- Every method locks the participant first, then the request, so two staff cannot deadlock or decide twice.
- No "receipt not accepted" email when the person is already Paid: it would contradict their status.
- While a request waits, that training is not offered as the next step on My Trainings.
- The home page counts paid and pending amounts the same way as Collections, or the two would disagree.
- Personal fields in the activity log show only that they changed.
