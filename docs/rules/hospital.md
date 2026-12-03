# Hospital module

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

- **Hospital = commerce (user's rule, 2026-10-21, replacing 2026-10-20's
  "hospital without Sales / Purchases / Suppliers"):** a patient IS a
  customer (`patients.client_id`, `App\Services\PatientClient` from the
  `Patient` saved hook: same email + company = same customer, else a new one
  with its login); a hospital bill IS a sale (`hospital_invoices.sale_id`,
  `hospital_payments.payment_sale_id`, `App\Services\HospitalSale`:
  medicines = their products with stock, other lines = the company's
  HMS-* service products; accounting comes from the sale, the hospital no
  longer posts its own entries); medicines are bought from suppliers. The
  hospital type has Sales, Purchases and Suppliers on (`BusinessTypes::EXCLUDE`
  = POS only); its demo has pharma suppliers, purchases and bills as sales.
- **Hospital phase 1 (user's analysis, 2026-10-25):** Hospital ->
  **Configuration** (`hms_setup`, `HospitalSetupController`): the company's
  shifts with their hours (`hms_shift_types`, `HospitalShifts::types()` --
  never the fixed constants), floors (`hms_floors`, map grid), rooms / offices /
  ER / nursing... (`hms_rooms`, position on the map) and beds in rooms; floor
  map editor (`FloorMap.vue`) + "Build from the wards" (`HospitalLayout`).
  A bed freed by discharge / transfer / ER close goes to **cleaning**
  (`HospitalBed::release()`), never straight to available; one click marks it
  clean. The admission desk is compact (patient / triage / destination on one
  line, windows for a new patient, the consultation data and a visual bed
  picker on the floor maps). In a hospital company the side menu starts hidden
  and every hospital screen shows the role's forms as buttons
  (`hospitalNav.js`, `HospitalQuickNav`, `/hospital/home`). Printouts: visitor
  pass and patient wristband with the record barcode (`hospitalPrint.js`).
- **Hospital phases 2-4 (2026-10-25):** the stay's administrative file and
  account (`HospitalAccount`, Admissions -> $: origin, coverage, consents,
  deposit, close -> one invoice with insurer / patient split, DRG rates); the
  clinical chart (`ClinicalDrawer.vue`, `HospitalClinicalController`: Kardex
  with wristband scan, SOAP notes, vitals, care / diet orders, consults,
  discharge plan, epicrisis; discharge keeps the bed until "Empty bed") and
  the **Control tower** (`/hospital/control-tower`). Lab: an inpatient's
  order is at least urgent, critical values alert until someone presses
  "Seen" (`critical_seen_at`), images / reports are private files
  (`files/company_{id}/lab/`). Shifts: Plan month / semester repeats a model
  week with rotation (`hms_shift_plans`, undo from today on), coverage
  calendar and the bell alert. **Patient portal** = the customer portal's
  "My hospital" (`PortalHospitalController`, only when the customer is a
  patient): the day's status the nurses publish (never diagnoses, results or
  medication), diet, visit hours, discharge prescriptions / home care /
  videos (Configuration -> Patient portal), appointments;
  `hospital:appointment-reminders` emails the patient 24 h before.
  **Doses: only today's can be recorded** (`HmsMedicationDose::recordableToday`);
  past days' unrecorded ones become `missed` ("Not given (not recorded)",
  `markMissed()` on opening the sheets + nightly command). **My round**
  (`/hospital/rounds`, `HospitalRoundsController`): the doctor's / nurse's
  patients of the shift on the floor plan with the numbered route, a card per
  patient (suffers from, allergies, today's doses, care due, vitals, recent
  labs) and the visit modal (`RoundVisit.vue`: Today / Nursing -- doses, care,
  vitals, "report a change" = nursing note (`hms_progress_notes.kind`) /
  Doctor -- SOAP and prescription on the active treatment).
  **Admission window + triage (user's rules, 2026-10-25):** the window
  (Admission) registers the patient, the money (private / public insurance, or
  a credit card = type + last 4 digits only) and why they come; arrival type
  (`er_cases.pathway`): **emergency** -> waiting for triage (the desk can't put
  them in a bed), **critical** -> an ER bed now, registration and triage
  completed after the patient is seen ("Registration pending" / "Complete
  registration"), **scheduled** (referred, e.g. surgery) -> must come with the
  money, waiting for a bed, no triage. **Triage** (role Triaje, `hms_triage`,
  `/hospital/triage`, `HospitalTriageController`): call the patient, vital
  signs, weight, height (BMI), reason, allergies / chronic / usual medication,
  level 1-5, send to a free ER bed. **Without financial data an emergency
  patient is never admitted to a ward** (`ErCase::hasFinancialData()`: desk
  call-in to a ward bed and ER close as "admitted" refuse it): waiting room or
  ER bed until sent home. The window's money goes with the stay
  (`Admission::payerFromArrival`, `admissions.card_type / card_last4`) and **at
  discharge a stay with insurance and / or a card is closed and paid**
  (`HospitalAccount::settleAtDischarge`: insurer's share = insurer payment,
  patient's share = the card, or the insurer when there is no card; invoice
  paid). Without financial data the account stays for the cashier.
  **Hospital demos stay alive** (`App\Support\HospitalDemoDay`,
  `php artisan hospital:demo-day`, daily 00:15, companies with hospital demo
  data): today's roster copied from the last day that has one, patients
  shared out among doctors / nurses, and four example stays (treatment, doses,
  diet, vitals, progress, labs with a critical glucose, interconsultations).
  A doctor's My patients also lists the inpatients they attend.

