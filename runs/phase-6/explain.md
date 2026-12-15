# t_lms_earning: query plans

MySQL 8.0.46, 45 000 sale + 5 000 refund + 1 000 payout rows, 300 teachers, after `ANALYZE TABLE`.
Queries are the ones in `src/Earnings/EarningStore.php`.

| # | Store method | Plan | Key | Rows | Extra |
|---|---|---|---|---|---|
| Q1 | `add()` | unique key decides | `uq_lms_earning_line` | | `INSERT IGNORE`, tested |
| Q2 | `salesOfOrder()` | ref | `idx_lms_earning_order` | 3 | |
| Q3 | `salesOfLines()` | range | `uq_lms_earning_line` | 4 (4 ids) | |
| Q4 | `balance()` | ref, teacher prefix | `idx_lms_earning_teacher` | 204 | temporary table of that teacher's rows |
| Q5 | `balances()` (20 teachers) | range | `idx_lms_earning_teacher` | 3 429 | temporary table of those teachers' rows |
| Q6 | `monthTotals()` one teacher | range, all three parts (key_len 19) | `idx_lms_earning_teacher` | 13 | temporary for GROUP BY |
| Q6 | `monthTotals()` 20 teachers | range, all three parts | `idx_lms_earning_teacher` | 333 | temporary for GROUP BY |
| Q6 | `monthByItem()` | range, all three parts | `idx_lms_earning_teacher` | 12 | temporary for GROUP BY |
| Q7 | `monthRows()` | range | `idx_lms_earning_teacher` | 12 | filesort of the month only |
| Q8 | `payouts()` | ref (teacher, kind) | `idx_lms_earning_teacher` | 4 | backward index scan, no filesort |
| Q9 | `teachers()` | range | `idx_lms_earning_teacher` | 148 | `Using index for group-by` (loose scan) |
| Q10 | `ofTeacher()` | ref | `idx_lms_earning_teacher` | 204 | filesort of one teacher's rows |
| | `hasRows()` | range, covering | `idx_lms_earning_teacher` | 204 | `Using index` |

## Without `s_kind` in Q6

The same month query with no `s_kind` condition: ref on the teacher prefix only, 204 rows read, 11 % kept.
That is every row of the teacher, not the month. The store always names the kinds (a test writes a row of
another kind and checks it stays out of every total).

## Notes

- Q4, Q5 and the month totals use a temporary table because `s_currency` is not in the key. It holds the
  rows of the teachers asked for, never the whole table. A teacher with 100 000 rows reads 100 000 index
  entries for a balance; no index change was made for that.
- Q10 filesorts one teacher's rows (`s_kind` sits between the teacher and the row id in the key). It is the
  privacy export only.
- Q9 pages with `fk_i_teacher_id > ?`, so the admin walks teachers in batches without a date-only index.
