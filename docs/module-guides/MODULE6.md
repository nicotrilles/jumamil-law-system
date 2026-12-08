# Module 6 — Print, sign and register

## 1. Install the update
No files were moved, so you can extract `jumamil-law-system-module6.zip` over your existing `C:\xampp\htdocs\jumamil-law-system` folder and choose "Replace files". If you edited `config/config.php` (database password), do not replace that one file. No database import is needed.

## 2. Run the automated tests
Open <http://localhost/jumamil-law-system/tests/run.php>. Expected: **162 of 162 passed** (138 earlier, 24 new). The tests clean up after themselves.

## 3. How the lifecycle works now
**Draft → Submitted → Approved → (print) → Awaiting wet-ink signature → (Attorney confirms each signature) → Signed (executed) → (registration recorded)**

- Printing is **not** signing. A printed document is only *waiting* for signatures.
- Each person signs the **paper** in ink. The Managing Attorney then records the **real signing date** for each signatory.
- The registration numbers are typed in **from the physical Notarial Register**. The system never creates them.

## 4. Click-through checklist
Use `staff1.dev` (Office Staff) and `attorney.dev` (Managing Attorney), in two browsers or a private window.
**Easiest start:** open an open request, add a new document, write a line of text, submit it as staff, approve it as the Attorney. (If sample document #2 is still waiting for review, you can use it instead.)

**Print (Office Staff)**
- [ ] On the approved document, the "Printing and signing" panel shows **Print this version**. A document that is *not* approved (a draft, for example) cannot be printed: its print page shows a message.
- [ ] Open the print page: you see the approved text, the three printing steps, and **Print this version**. There is no result form yet.
- [ ] Click **Print this version**. The browser's **print window opens by itself**. In it, choose "Save as PDF" and save: the PDF contains **only the document text**, with no menu, sidebar or buttons. Close the window.
- [ ] The page now asks "How did the printing go?". In phpMyAdmin, `document_prints` has a row with `print_outcome = attempted`, and the document status is **still** `approved_for_printing`, and `document_executions` has **no** row.
- [ ] Click **Printing failed**: another row (`failed`) is added; the status does not change; you can print again.
- [ ] Print again and click **It printed successfully**: the status becomes `awaiting_wet_ink_signature` and the document page says it is waiting for wet-ink signatures. `document_prints` shows the whole sequence (attempted, failed, attempted, succeeded).

**Signatories (Office Staff)**
- [ ] Open "Signatories and signing". Add a client of the request (the name fills in by itself), with a capacity, as **Required**. Try to add without choosing Required/Optional: refused.
- [ ] Add a second person as **Optional**. Adding the same name again is refused. Add and remove a third one to see **Remove**.
- [ ] As staff there is **no** "Confirm signed" button, and a message says only the Attorney confirms.

**Confirm signing (Managing Attorney)**
- [ ] On the dashboard, "Documents needing your action" lists the document and opens the signing page. Each signatory has a date field and **Confirm signed**.
- [ ] A future date is refused. Confirm the **Optional** signatory with a real date: the document is **not** signed yet.
- [ ] Confirm the **Required** signatory: the document becomes **Signed (executed)**. In phpMyAdmin, `document_executions` has a row per confirmation with the signing date, `confirmed_by`, and a separate `recorded_at` time.
- [ ] Confirming the same signatory a second time is refused; the first date is unchanged. After signing, signatories can no longer be added or removed.

**Registration (Office Staff)**
- [ ] The signed document shows a "Notarial registration" panel with **Record registration**. Saving with all four fields empty is refused.
- [ ] Enter Doc. No., Book No., Page No. and Series of. Saving shows them on the document page and in `document_registrations`.
- [ ] Try the sample values Doc. No. `1024` and Series `2026` (document #4 already has them): a yellow warning asks you to check the register before saving anyway.
- [ ] **Correct registration**: changing the page number without a reason is refused; with a reason it is saved. The correction history shows the old value crossed out and the new one, plus the reason. `registration_changes` has the before/after values.
- [ ] Sample document **#4** is already signed and registered. Open it to see two signatories with signing dates, a registration, and a correction history (page 52 changed to 53).

**Completing the request**
- [ ] A request whose required documents are all signed can now be **completed** (its documents of other requests are not affected). After completion, registration on its documents is locked.

## 5. Real vs placeholder
- **Real:** print only the approved version; recorded print attempts and results; print page that prints only the text; signatories; Attorney's confirmation of wet-ink signing with the real date; automatic "Signed" status; notarial registration with corrections and history; dashboard lists for each stage.
- **Placeholder:** scanning and archiving (Module 7). A signed document is not archived yet.
- **Not provided:** there is no way to change or remove a confirmed signing or a print record.

## 6. Provisional rules (not decided by the owner or Attorney yet)
Tell me if any should work differently.
1. Each print is **two records**: "attempted" when you click Print, then "succeeded" or "failed" when you say how it went. The final list of outcomes is still undecided (question A24). "Succeeded" is the user's own confirmation.
2. Only a **successful** print moves the document to "Awaiting wet-ink signature". Reprinting is allowed until the document is signed.
3. Both Office Staff and the Attorney can add and remove signatories (until signing is confirmed). "Required or optional" is asked every time, with no default.
4. **Only the Managing Attorney** confirms signing, only **after a successful print**, with a real date that is not in the future.
5. The document becomes **Signed** when **every required signatory is confirmed** and there is **at least one** required signatory. A document with only optional signatories never becomes signed by itself.
6. A **wrongly recorded signing cannot be corrected** yet (question A13). Handling that needs a decision.
7. Registration can only be recorded **after the document is signed**. Both roles may record and correct it. At least one of the four fields is needed; they are free text with no format rules (questions A9, A9b). One registration per document for now (question A7).
8. Registration and signatories are **locked once the request is completed or cancelled**.
9. A duplicate Doc. No. in the same Series gives a **warning**, not a block.

## 7. Next: Module 7 — Scans and archive
Upload an original scan (kept unchanged), link a page range to a signed document, enter and verify the archive details by hand, and replace an archive without losing the old one. (OCR stays a future feature.)
