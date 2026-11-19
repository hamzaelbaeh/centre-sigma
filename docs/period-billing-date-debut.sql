-- Period billing — class start dates. NOT RUN. To execute ONLY after Hamza's approval (backup first).
-- After the migration, every class has date_debut = NULL = "not started" => its students get NO new invoices
-- (existing invoices are untouched). Suggested values below come from the live data on 2026-11-19
-- (earliest invoice month / earliest date_inscription of each class's students).
--
-- id | class                                   | students (Actif) | first invoice | first inscription | suggested
--  3 | القسم 1 (1-3 primaire)                   | 12               | 2026-10       | 2026-10-01        | 2026-10-01
--  4 | القسم 2 (4-6 primaire)                   | 21               | 2026-09       | 2026-09-28        | 2026-09-28
--  6 | الثانية بكالوريا PC - الرياضيات            | 9 (+1 Suspendu)  | 2026-09       | 2026-09-24        | 2026-09-24  (Hamza: "running since October" -> 2026-10-01 is also fine; only Nov+ invoices are generated anyway)
--
-- Setting it through this SQL creates NO invoice. Setting it through the class edit form (UI) immediately creates
-- the CURRENT month's missing invoices for that class's students (full month here, since the classes started before November).
UPDATE classes SET date_debut = '2026-10-01' WHERE id = 3;
UPDATE classes SET date_debut = '2026-09-28' WHERE id = 4;
UPDATE classes SET date_debut = '2026-09-24' WHERE id = 6;
-- Same via artisan tinker:
-- php artisan tinker --execute="App\Models\SchoolClass::whereKey(3)->update(['date_debut'=>'2026-10-01']); App\Models\SchoolClass::whereKey(4)->update(['date_debut'=>'2026-09-28']); App\Models\SchoolClass::whereKey(6)->update(['date_debut'=>'2026-09-24']);"
