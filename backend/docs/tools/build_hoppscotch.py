#!/usr/bin/env python3
"""Builds docs/hoppscotch_collection.json (Hoppscotch-native: collection v:1, request v:"1")
and checks that every admin, student and patient route in `php artisan route:list` is covered.

    python3 docs/tools/build_hoppscotch.py      # from the project root; exits 1 if a route is missing

Run it at the end of every phase after adding requests for the new endpoints.
The collection is meant to run top to bottom on a fresh `php artisan migrate:fresh --seed`.
"""
import json, os, subprocess, sys

PROJECT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))
covered = set()   # (METHOD, uri) pairs covered by at least one request


def req(name, method, path, route=None, auth="admin_token", body=None, params=None, headers=None, test="", raw_url=False):
    """route = the Laravel uri this request exercises, e.g. 'api/admin/batches/{batch}'."""
    if route:
        covered.add((method, route))
    hdrs = [{"key": "Accept", "value": "application/json", "active": True}]
    hdrs += [{"key": k, "value": v, "active": True} for k, v in (headers or {}).items()]
    return {
        "v": "1",
        "name": name,
        "endpoint": path if raw_url else "<<base_url>>/api/admin" + path,
        "method": method,
        "params": [{"key": k, "value": str(v), "active": True} for k, v in (params or {}).items()],
        "headers": hdrs,
        "auth": {"authType": "bearer", "authActive": True, "token": f"<<{auth}>>"} if auth else {"authType": "none", "authActive": True},
        "preRequestScript": "",
        "testScript": test,
        "body": body if isinstance(body, dict) and body.get("contentType") == "multipart/form-data"
                else {"contentType": "application/json", "body": json.dumps(body, ensure_ascii=False, indent=2)} if body is not None
                else {"contentType": None, "body": None},
    }


def multipart(fields):
    """fields: {name: value} or {name: None} for a file the user picks in Hoppscotch."""
    return {"contentType": "multipart/form-data", "body": [
        {"key": k, "value": [] if v is None else v, "active": True, "isFile": v is None} for k, v in fields.items()]}


def save_codes(prefix, count=3):
    """Test script for a CSV download: keeps serial / activation code / backup code of the first cards."""
    return (f"// codes -> {prefix}\n"
            "const rows = pw.response.body.trim().split(\"\\n\").slice(1).map(l => l.split(\",\"));\n"
            f"rows.slice(0, {count}).forEach((r, i) => {{ pw.env.set(`{prefix}_serial_${{i + 1}}`, r[0]); "
            f"pw.env.set(`{prefix}_code_${{i + 1}}`, r[1]); pw.env.set(`{prefix}_backup_${{i + 1}}`, r[2]); }});\n")


def expect(status, code=None):
    s = f'pw.test("HTTP {status}", () => {{ pw.expect(pw.response.status).toBe({status}); }});'
    if code:
        s += f'\npw.test("code {code}", () => {{ pw.expect(pw.response.body.code).toBe("{code}"); }});'
    return s


def save(var, expr):
    return f'pw.env.set("{var}", String({expr}));'


def folder(name, requests):
    return {"v": 1, "name": name, "folders": [], "requests": requests}


U, B, O, V = "api/admin/universities", "api/admin/batches", "api/admin/offices", "api/admin/verifications"
S, R = "api/admin/students", "api/admin/reports"

auth = folder("Auth", [
    req("Login – super admin (saves admin_token)", "POST", "/login", "api/admin/login", auth=None,
        body={"email": "admin@dental.com", "password": "admin12345"},
        test='pw.env.set("admin_token", pw.response.body.token);\n' + expect(200)),
    req("Login – auditor (saves auditor_token)", "POST", "/login", "api/admin/login", auth=None,
        body={"email": "auditor@dental.com", "password": "admin12345"},
        test='pw.env.set("auditor_token", pw.response.body.token);\n' + expect(200)),
    req("Login – support (saves support_token)", "POST", "/login", "api/admin/login", auth=None,
        body={"email": "support@dental.com", "password": "admin12345"},
        test='pw.env.set("support_token", pw.response.body.token);\n' + expect(200)),
    req("✗ 401 Login – wrong password", "POST", "/login", "api/admin/login", auth=None,
        body={"email": "admin@dental.com", "password": "wrong"}, test=expect(401, "invalid_credentials")),
    req("Me – role and permissions", "GET", "/me", "api/admin/me", test=expect(200)),
    req("Me – as support", "GET", "/me", "api/admin/me", auth="support_token", test=expect(200)),
])

universities = folder("Universities", [
    req("List universities (journey + counts)", "GET", "/universities", U, params={"page": 1, "page_size": 20}, test=expect(200)),
    req("Search universities (q)", "GET", "/universities", U, params={"q": "دمشق"}, test=expect(200)),
    req("Show university", "GET", "/universities/<<university_id>>", U + "/{university}", test=expect(200)),
    req("Create university (saves scratch_university_id)", "POST", "/universities", U,
        body={"name": "جامعة تجريبية", "city": "حماة", "prefix": "TS", "default_validity_days": 180},
        test=save("scratch_university_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 422 Create university – invalid prefix", "POST", "/universities", U,
        body={"name": "X", "city": "Y", "prefix": "lower"}, test=expect(422, "validation_failed")),
    req("✗ 403 Create university – as support", "POST", "/universities", U, auth="support_token",
        body={"name": "X", "city": "Y", "prefix": "XY"}, test=expect(403, "forbidden")),
    req("Update university (PUT)", "PUT", "/universities/<<scratch_university_id>>", U + "/{university}",
        body={"name": "جامعة تجريبية 2"}, test=expect(200)),
    req("Update university (PATCH)", "PATCH", "/universities/<<scratch_university_id>>", U + "/{university}",
        body={"accepts_activation": False}, test=expect(200)),
    req("Delete university (scratch one only)", "DELETE", "/universities/<<scratch_university_id>>", U + "/{university}", test=expect(200)),
])

TM = "api/admin/terms"
terms = folder("Terms (free course)", [
    req("List terms (saves term_id)", "GET", "/terms", TM,
        test='if (pw.response.body.data.length) pw.env.set("term_id", String(pw.response.body.data[0].id));\n' + expect(200)),
    req("Create a term (409 when the dates overlap another term)", "POST", "/terms", TM,
        body={"name_ar": "الفصل الأول", "starts_on": "2026-12-01", "ends_on": "2027-04-30"},
        test='pw.test("201 or 409", () => { pw.expect([201, 409].includes(pw.response.status)).toBe(true); });'),
    req("✗ 403 Create a term – as auditor", "POST", "/terms", TM, auth="auditor_token",
        body={"name_ar": "x", "starts_on": "2030-01-01", "ends_on": "2030-02-01"}, test=expect(403, "forbidden")),
    req("Rename a term", "PATCH", "/terms/<<term_id>>", TM + "/{term}", body={"name_ar": "الفصل الأول"}, test=expect(200)),
])

AY = "api/admin/academic-years"
academic_years = folder("Academic years", [
    req("List academic years (usage counts)", "GET", "/academic-years", AY,
        test='if (pw.response.body.data.length) pw.env.set("academic_year_id", String(pw.response.body.data[0].id));\n' + expect(200)),
    req("List academic years – as support (read is open to every role)", "GET", "/academic-years", AY, auth="support_token", test=expect(200)),
    req("Create academic year 'year_3' (saves new_year_id; 422 on a 2nd run: codes are unique)", "POST", "/academic-years", AY,
        body={"code": "year_3", "name_ar": "السنة الثالثة", "sort_order": 3},
        test='if (pw.response.status === 201) pw.env.set("new_year_id", String(pw.response.body.id));\n'
             'pw.test("201 or 422", () => { pw.expect([201, 422].includes(pw.response.status)).toBe(true); });'),
    req("✗ 422 Create academic year – bad code format", "POST", "/academic-years", AY,
        body={"code": "Third Year", "name_ar": "x"}, test=expect(422, "validation_failed")),
    req("✗ 403 Create academic year – as auditor", "POST", "/academic-years", AY, auth="auditor_token",
        body={"code": "year_9", "name_ar": "x"}, test=expect(403, "forbidden")),
    req("Rename / reorder an academic year", "PATCH", "/academic-years/<<academic_year_id>>", AY + "/{academicYear}",
        body={"name_ar": "السنة الرابعة", "sort_order": 4}, test=expect(200)),
    req("✗ 422 Change the code of a year (immutable)", "PATCH", "/academic-years/<<academic_year_id>>", AY + "/{academicYear}",
        body={"code": "four"}, test=expect(422, "validation_failed")),
    req("Public: active years for the sign-up screen (no token)", "GET", "<<base_url>>/api/app/v1/academic-years", "api/app/v1/academic-years",
        auth=None, raw_url=True, test=expect(200)),
    req("Public: universities for the sign-up screen (no token)", "GET", "<<base_url>>/api/app/v1/universities", "api/app/v1/universities",
        auth=None, raw_url=True, test=expect(200)),
])

courses = folder("Courses", [
    req("List courses of a university", "GET", "/universities/<<university_id>>/courses", U + "/{university}/courses", test=expect(200)),
    req("Create course with tasks (saves course_id)", "POST", "/universities/<<university_id>>/courses", U + "/{university}/courses",
        body={"name": "تقويم الأسنان", "academic_year": "4th", "description": "Orthodontics",
              "tasks": [{"task_name": "أخذ طبعة", "patients_per_task": 2}, {"task_name": "تركيب جهاز", "patients_per_task": 1}]},
        test=save("course_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 422 Create course – unknown academic year", "POST", "/universities/<<university_id>>/courses", U + "/{university}/courses",
        body={"name": "X", "academic_year": "9th", "tasks": [{"task_name": "A", "patients_per_task": 1}]}, test=expect(422, "validation_failed")),
    req("Update course", "PUT", "/courses/<<course_id>>", "api/admin/courses/{course}", body={"description": "Updated"}, test=expect(200)),
])

tiers = folder("Tiers", [
    req("List tiers of a university", "GET", "/universities/<<university_id>>/tiers", U + "/{university}/tiers", test=expect(200)),
    req("Create tier (saves new_tier_id)", "POST", "/universities/<<university_id>>/tiers", U + "/{university}/tiers",
        body={"name": "مقرران", "course_count": 1, "price": 90000, "office_commission": 9000},
        test=save("new_tier_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 422 Create tier – commission ≥ price", "POST", "/universities/<<university_id>>/tiers", U + "/{university}/tiers",
        body={"name": "X", "course_count": 1, "price": 1000, "office_commission": 1000}, test=expect(422, "unprocessable")),
    req("Update tier", "PUT", "/tiers/<<new_tier_id>>", "api/admin/tiers/{tier}", body={"name": "مقرران (معدل)"}, test=expect(200)),
])

offices = folder("Offices & Finance", [
    req("List offices of a university (balance, overdue, credit_owed)", "GET", "/universities/<<university_id>>/offices", U + "/{university}/offices", test=expect(200)),
    req("Create prepaid office (saves prepaid_office_id)", "POST", "/universities/<<university_id>>/offices", U + "/{university}/offices",
        body={"name": "كشك الكلية", "deal_type": "prepaid"},
        test=save("prepaid_office_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Update office", "PUT", "/offices/<<prepaid_office_id>>", "api/admin/offices/{office}", body={"name": "كشك الكلية - المدخل"}, test=expect(200)),
    req("All offices (paginated)", "GET", "/offices", O, params={"page": 1, "page_size": 20}, test=expect(200)),
    req("Overdue offices only", "GET", "/offices", O, params={"overdue": "true"}, test=expect(200)),
    req("Offices we owe money to (credit_owed)", "GET", "/offices", O, params={"credit_owed": 1}, test=expect(200)),
    req("Show office (balance, overdue, credit_owed, cards received)", "GET", "/offices/<<prepaid_office_id>>", O + "/{office}", test=expect(200)),
    req("Office ledger (newest first)", "GET", "/offices/<<prepaid_office_id>>/ledger", O + "/{office}/ledger", params={"page": 1}, test=expect(200)),
    req("Record payment (Idempotency-Key)", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        auth="auditor_token", headers={"Idempotency-Key": "pay-hopp-0001"}, body={"amount": 100000, "receipt_no": "R-1001"}, test=expect(201)),
    req("Record payment again – same key → replayed", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        auth="auditor_token", headers={"Idempotency-Key": "pay-hopp-0001"}, body={"amount": 100000, "receipt_no": "R-1001"},
        test=expect(201) + '\npw.test("replayed", () => { pw.expect(pw.response.headers.find(h => h.key.toLowerCase() === "idempotent-replayed").value).toBe("true"); });'),
    req("Record payment – Arabic digits", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        body={"amount": "٥٠٬٠٠٠", "receipt_no": "إيصال-٢٠٠٢"}, test=expect(201)),
    req("✗ 409 Payment – receipt already used", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        body={"amount": 5000, "receipt_no": "R-1001"}, test=expect(409, "receipt_already_used")),
    req("✗ 422 Payment – amount not a positive integer", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        body={"amount": "12.5", "receipt_no": "R-9"}, test=expect(422, "validation_failed")),
    req("✗ 403 Payment – as support", "POST", "/offices/<<prepaid_office_id>>/payments", O + "/{office}/payments",
        auth="support_token", body={"amount": 100, "receipt_no": "R-SUP"}, test=expect(403, "forbidden")),
    req("Post adjustment (negative = office owes less)", "POST", "/offices/<<prepaid_office_id>>/adjustments", O + "/{office}/adjustments",
        body={"amount": -90000, "reason": "Credit for unactivated cards of a disabled batch", "ref": "B-0001"}, test=expect(201)),
    req("✗ 422 Adjustment – missing reason", "POST", "/offices/<<prepaid_office_id>>/adjustments", O + "/{office}/adjustments",
        body={"amount": 1000}, test=expect(422, "validation_failed")),
    req("✗ 422 Adjustment – zero amount", "POST", "/offices/<<prepaid_office_id>>/adjustments", O + "/{office}/adjustments",
        body={"amount": 0, "reason": "x"}, test=expect(422, "validation_failed")),
    req("✗ 403 Adjustment – as support", "POST", "/offices/<<prepaid_office_id>>/adjustments", O + "/{office}/adjustments",
        auth="support_token", body={"amount": 1000, "reason": "x"}, test=expect(403, "forbidden")),
])

batches = folder("Batches", [
    req("Preview batch", "POST", "/batches/preview", B + "/preview",
        body={"university_id": 1, "tier_id": 1, "quantity": 20}, test=expect(200)),
    req("✗ 403 Preview – as support", "POST", "/batches/preview", B + "/preview", auth="support_token",
        body={"university_id": 1, "tier_id": 1, "quantity": 20}, test=expect(403, "forbidden")),
    req("Create batch (Idempotency-Key, saves batch_id)", "POST", "/batches", B, headers={"Idempotency-Key": "batch-hopp-0001"},
        body={"university_id": 1, "tier_id": 1, "quantity": 20},
        test=save("batch_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Create batch again – same key → replayed", "POST", "/batches", B, headers={"Idempotency-Key": "batch-hopp-0001"},
        body={"university_id": 1, "tier_id": 1, "quantity": 20}, test=expect(201)),
    req("✗ 409 Change the university prefix – locked by the first batch", "PUT", "/universities/<<university_id>>", U + "/{university}",
        body={"prefix": "DX"}, test=expect(409, "prefix_locked")),
    req("✗ 403 Create batch – as support", "POST", "/batches", B, auth="support_token",
        body={"university_id": 1, "tier_id": 1, "quantity": 5}, test=expect(403, "forbidden")),
    req("✗ 422 Create batch – quantity over 10,000", "POST", "/batches", B,
        body={"university_id": 1, "tier_id": 1, "quantity": 10001}, test=expect(422, "validation_failed")),
    req("Create large batch → pending_approval (saves large_batch_id)", "POST", "/batches", B,
        body={"university_id": 1, "tier_id": 1, "quantity": 2000},
        test=save("large_batch_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 403 Approve own large batch (creator = super admin)", "POST", "/batches/<<large_batch_id>>/approve", B + "/{batch}/approve",
        test=expect(403, "self_approval_forbidden")),
    req("✗ 403 Approve – as support", "POST", "/batches/<<large_batch_id>>/approve", B + "/{batch}/approve", auth="support_token",
        test=expect(403, "forbidden")),
    req("Approve large batch – as auditor", "POST", "/batches/<<large_batch_id>>/approve", B + "/{batch}/approve", auth="auditor_token",
        test=expect(200)),
    req("✗ 409 Approve again", "POST", "/batches/<<large_batch_id>>/approve", B + "/{batch}/approve", auth="auditor_token",
        test=expect(409, "invalid_batch_state")),
    req("✗ 409 Retry generation – batch is not stuck", "POST", "/batches/<<batch_id>>/retry-generation", B + "/{batch}/retry-generation",
        test=expect(409, "invalid_batch_state")),
    req("List batches (counts per tab)", "GET", "/batches", B, params={"page": 1, "page_size": 20}, test=expect(200)),
    req("List batches – awaiting print", "GET", "/batches", B, params={"filter": "awaiting_print"}, test=expect(200)),
    req("Show batch (stage indicator)", "GET", "/batches/<<batch_id>>", B + "/{batch}", test=expect(200)),
    req("Export CSV (saves download_url – one time, 15 min)", "POST", "/batches/<<batch_id>>/export", B + "/{batch}/export",
        body={"format": "CSV"}, test='pw.env.set("download_url", pw.response.body.download_url);\n' + expect(200)),
    req("✗ 409 Export again", "POST", "/batches/<<batch_id>>/export", B + "/{batch}/export",
        body={"format": "CSV"}, test=expect(409, "batch_already_exported")),
    req("✗ 422 Export PDF (not available yet)", "POST", "/batches/<<large_batch_id>>/export", B + "/{batch}/export",
        body={"format": "PDF"}, test=expect(422, "export_format_not_supported")),
    req("Download CSV (signed link, no token; saves old_* card codes)", "GET", "<<download_url>>", B + "/{batch}/download", auth=None, raw_url=True,
        test=save_codes("old", 1) + expect(200)),
    req("✗ 410 Download again", "GET", "<<download_url>>", B + "/{batch}/download", auth=None, raw_url=True,
        test=expect(410, "export_already_downloaded")),
    req("Deliver to prepaid office (ledger entry)", "POST", "/batches/<<batch_id>>/deliver", B + "/{batch}/deliver",
        body={"office_id": "<<prepaid_office_id>>"}, test=expect(200)),
    req("✗ 409 Deliver again", "POST", "/batches/<<batch_id>>/deliver", B + "/{batch}/deliver",
        body={"office_id": "<<prepaid_office_id>>"}, test=expect(409, "invalid_batch_state")),
    req("✗ 403 Deliver – as auditor", "POST", "/batches/<<batch_id>>/deliver", B + "/{batch}/deliver", auth="auditor_token",
        body={"office_id": "<<prepaid_office_id>>"}, test=expect(403, "forbidden")),
    req("✗ 422 Disable without confirm", "POST", "/batches/<<batch_id>>/disable", B + "/{batch}/disable",
        body={}, test=expect(422, "validation_failed")),
    req("Disable delivered batch (shows suggested_adjustment)", "POST", "/batches/<<batch_id>>/disable", B + "/{batch}/disable",
        body={"confirm": True, "reason": "Office reported a lost box"}, test=expect(200)),
    req("✗ 409 Disable again", "POST", "/batches/<<batch_id>>/disable", B + "/{batch}/disable",
        body={"confirm": True}, test=expect(409, "invalid_batch_state")),
])

cards = folder("Cards", [
    req("Lookup card", "GET", "/cards/DM-000007", "api/admin/cards/{serial}", auth="support_token", test=expect(200)),
    req("Lookup card – short lowercase form", "GET", "/cards/dm-7", "api/admin/cards/{serial}", auth="support_token", test=expect(200)),
    req("✗ 422 Lookup – bad serial format", "GET", "/cards/DM-1234567", "api/admin/cards/{serial}", test=expect(422, "invalid_serial_format")),
    req("✗ 404 Lookup – no such card", "GET", "/cards/DM-999999", "api/admin/cards/{serial}", test=expect(404, "card_not_found")),
])

verifications = folder("Verifications", [
    req("Pending queue (oldest first, pending_count)", "GET", "/verifications", V, auth="auditor_token",
        params={"status": "pending", "page": 1},
        test='if (pw.response.body.data.length) pw.env.set("verification_id", String(pw.response.body.data[0].id));\n' + expect(200)),
    req("Approved list", "GET", "/verifications", V, auth="auditor_token", params={"status": "approved"}, test=expect(200)),
    req("✗ 403 Queue – as support", "GET", "/verifications", V, auth="support_token", test=expect(403, "forbidden")),
    req("Show request (saves document_url, 5 min; audited)", "GET", "/verifications/<<verification_id>>", V + "/{verification}", auth="auditor_token",
        test='pw.env.set("document_url", pw.response.body.document.url);\n' + expect(200)),
    req("Open document (signed link, no token)", "GET", "<<document_url>>", V + "/{verification}/document", auth=None, raw_url=True, test=expect(200)),
    req("✗ 422 Reject without reason", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision", auth="auditor_token",
        body={"decision": "rejected"}, test=expect(422, "validation_failed")),
    req("✗ 422 Reject with unknown reason", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision", auth="auditor_token",
        body={"decision": "rejected", "reason": "looks_fake"}, test=expect(422, "validation_failed")),
    req("✗ 403 Decide – as support", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision", auth="support_token",
        body={"decision": "approved"}, test=expect(403, "forbidden")),
    req("Approve", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision", auth="auditor_token",
        body={"decision": "approved"}, test=expect(200)),
    req("✗ 409 Decide again (already decided)", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision", auth="auditor_token",
        body={"decision": "rejected", "reason": "image_unclear"}, test=expect(409, "verification_already_decided")),
    req("Reject with reason (use on another pending request)", "POST", "/verifications/<<verification_id>>/decision", V + "/{verification}/decision",
        auth="auditor_token", body={"decision": "rejected", "reason": "name_mismatch"}),
])

credit = lambda course_var: {"course_id": f"<<{course_var}>>", "reason": "qr_unreadable", "ticket_ref": "ZD-4471"}
students = folder("Students", [
    req("List students", "GET", "/students", S, auth="support_token", params={"page": 1, "page_size": 20}, test=expect(200)),
    req("Search students (name / university number / phone)", "GET", "/students", S, auth="support_token", params={"q": "Sara"}, test=expect(200)),
    req("Filter students by status and university", "GET", "/students", S, auth="support_token",
        params={"status": "verified", "university_id": "<<university_id>>"}, test=expect(200)),
    req("✗ 422 Filter – unknown status", "GET", "/students", S, auth="support_token", params={"status": "banned"}, test=expect(422, "validation_failed")),
    req("Show student (support view)", "GET", "/students/<<student_id>>", S + "/{student}", auth="support_token", test=expect(200)),
    req("Create a 3rd course for the cap demo (saves course_id_3)", "POST", "/universities/<<university_id>>/courses", U + "/{university}/courses",
        body={"name": "جراحة فموية", "academic_year": "5th", "tasks": [{"task_name": "قلع بسيط", "patients_per_task": 3}]},
        test=save("course_id_3", "pw.response.body.id") + "\n" + expect(201)),
    req("Manual credit #1 – as support", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        auth="support_token", body=credit("seed_course_id"), test=expect(201)),
    req("Manual credit #2 – as support", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        auth="support_token", body=credit("course_id"), test=expect(201)),
    req("✗ 403 Manual credit #3 – support cap (2 per student) reached", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        auth="support_token", body=credit("course_id_3"), test=expect(403, "manual_credit_cap_reached")),
    req("Manual credit #3 – as auditor (no cap)", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        auth="auditor_token", body=credit("course_id_3"), test=expect(201)),
    req("✗ 409 Manual credit – course already held", "POST", "/students/<<other_student_id>>/manual-credits", S + "/{student}/manual-credits",
        body=credit("seed_course_id"), test=expect(409, "course_already_held")),
    req("✗ 422 Manual credit – missing ticket_ref", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        body={"course_id": "<<seed_course_id>>", "reason": "print_error"}, test=expect(422, "validation_failed")),
    req("✗ 422 Manual credit – unknown reason", "POST", "/students/<<student_id>>/manual-credits", S + "/{student}/manual-credits",
        body={"course_id": "<<seed_course_id>>", "reason": "lost_card", "ticket_ref": "T"}, test=expect(422, "validation_failed")),
    req("Change university (holds subscriptions)", "POST", "/students/<<student_id>>/change-university", S + "/{student}/change-university",
        auth="support_token", body={"university_id": "<<other_university_id>>"}, test=expect(200)),
    req("✗ 422 Change university – same university", "POST", "/students/<<student_id>>/change-university", S + "/{student}/change-university",
        auth="support_token", body={"university_id": "<<other_university_id>>"}, test=expect(422, "same_university")),
])

patients = folder("Patients & Reports", [
    req("Patient stats", "GET", "/patients/stats", "api/admin/patients/stats", auth="support_token", test=expect(200)),
    req("List patients (medical alerts, cancellations x/3)", "GET", "/patients", "api/admin/patients", auth="support_token",
        params={"page": 1}, test=expect(200)),
    req("Search patients (q)", "GET", "/patients", "api/admin/patients", auth="support_token", params={"q": "Huda"}, test=expect(200)),
    req("List open reports", "GET", "/reports", R, auth="support_token", params={"status": "open"}, test=expect(200)),
    req("Show report (patient, student, booking, actions)", "GET", "/reports/<<report_id>>", R + "/{report}", auth="support_token", test=expect(200)),
    req("Report action WARN – report stays open", "POST", "/reports/<<report_id>>/actions", R + "/{report}/actions",
        auth="support_token", body={"action": "WARN"}, test=expect(200)),
    req("✗ 422 Report action – unknown action", "POST", "/reports/<<report_id>>/actions", R + "/{report}/actions",
        auth="support_token", body={"action": "CANCEL_BOOKING"}, test=expect(422, "validation_failed")),
    req("Report action HIDE_CARD – hides the student's card and closes", "POST", "/reports/<<report_id>>/actions", R + "/{report}/actions",
        auth="auditor_token", body={"action": "HIDE_CARD"}, test=expect(200)),
    req("✗ 409 Report action on a closed report", "POST", "/reports/<<report_id>>/actions", R + "/{report}/actions",
        body={"action": "CLOSE"}, test=expect(409, "report_closed")),
    req("List closed reports", "GET", "/reports", R, auth="support_token", params={"status": "closed"}, test=expect(200)),
    req("Show the card again (undo HIDE_CARD) – as auditor", "POST", "/students/<<other_student_id>>/card-visibility", S + "/{student}/card-visibility",
        auth="auditor_token", body={"visible": True, "reason": "Report resolved with the patient"}, test=expect(200)),
    req("✗ 409 Card visibility – nothing to change", "POST", "/students/<<other_student_id>>/card-visibility", S + "/{student}/card-visibility",
        auth="auditor_token", body={"visible": True}, test=expect(409, "card_visibility_unchanged")),
    req("✗ 403 Card visibility – as support", "POST", "/students/<<other_student_id>>/card-visibility", S + "/{student}/card-visibility",
        auth="support_token", body={"visible": False}, test=expect(403, "forbidden")),
])

AA, FA = "api/admin/activation-attempts", "api/admin/fraud-alerts"
monitoring = folder("Monitoring", [
    req("Activation log (newest first)", "GET", "/activation-attempts", AA, auth="support_token", params={"page": 1, "page_size": 20}, test=expect(200)),
    req("Activation log – failed only, one university", "GET", "/activation-attempts", AA, auth="support_token",
        params={"success": "false", "university_id": "<<university_id>>"}, test=expect(200)),
    req("Activation log – successful only (success=true; 1/0 also work)", "GET", "/activation-attempts", AA, auth="support_token",
        params={"success": "true"}, test=expect(200)),
    req("Activation log – date range and serial search", "GET", "/activation-attempts", AA, auth="support_token",
        params={"from": "2026-01-01", "to": "2030-12-31", "q": "DM-000"}, test=expect(200)),
    req("Activation log – one device", "GET", "/activation-attempts", AA, auth="support_token", params={"device_id": "device-sara-1"}, test=expect(200)),
    req("✗ 422 Activation log – 'to' before 'from'", "GET", "/activation-attempts", AA, auth="support_token",
        params={"from": "2026-11-10", "to": "2026-11-01"}, test=expect(422, "validation_failed")),
    req("Fraud alerts (open_count)", "GET", "/fraud-alerts", FA, auth="support_token", params={"status": "open"},
        test='if (pw.response.body.data.length) pw.env.set("fraud_alert_id", String(pw.response.body.data[0].id));\n' + expect(200)),
    req("✗ 403 Review fraud alert – as support", "POST", "/fraud-alerts/<<fraud_alert_id>>/review", FA + "/{alert}/review",
        auth="support_token", body={"note": "x"}, test=expect(403, "forbidden")),
    req("Review fraud alert – as auditor", "POST", "/fraud-alerts/<<fraud_alert_id>>/review", FA + "/{alert}/review",
        auth="auditor_token", body={"note": "Student called, device was shared by mistake"}, test=expect(200)),
    req("✗ 409 Review again", "POST", "/fraud-alerts/<<fraud_alert_id>>/review", FA + "/{alert}/review",
        auth="auditor_token", body={}, test=expect(409, "alert_already_reviewed")),
])

AD = "api/admin/admins"
panel_users = folder("Panel users", [
    req("List panel users (role descriptions)", "GET", "/admins", AD, test=expect(200)),
    req("✗ 403 List panel users – as auditor", "GET", "/admins", AD, auth="auditor_token", test=expect(403, "forbidden")),
    req("Create panel user (saves new_admin_id)", "POST", "/admins", AD,
        body={"full_name": "Nour Hamdan", "email": "nour@dental.com", "role": "support", "password": "nour-initial-pass"},
        test=save("new_admin_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 422 Create – password under 12 characters", "POST", "/admins", AD,
        body={"full_name": "X", "email": "x@dental.com", "role": "support", "password": "short-pass"}, test=expect(422, "validation_failed")),
    req("✗ 422 Create – email already used", "POST", "/admins", AD,
        body={"full_name": "X", "email": "admin@dental.com", "role": "support", "password": "a-long-password"}, test=expect(422, "validation_failed")),
    req("Login as the new user (saves new_admin_token)", "POST", "/login", "api/admin/login", auth=None,
        body={"email": "nour@dental.com", "password": "nour-initial-pass"},
        test='pw.env.set("new_admin_token", pw.response.body.token);\n' + expect(200)),
    req("Change own password (new user; other sessions signed out)", "POST", "/me/password", "api/admin/me/password", auth="new_admin_token",
        body={"current_password": "nour-initial-pass", "new_password": "nour-new-password"}, test=expect(200)),
    req("✗ 422 Change own password – wrong current password", "POST", "/me/password", "api/admin/me/password", auth="new_admin_token",
        body={"current_password": "wrong", "new_password": "another-password"}, test=expect(422, "current_password_incorrect")),
    req("Change role (support → auditor)", "PATCH", "/admins/<<new_admin_id>>", AD + "/{admin}", body={"role": "auditor"}, test=expect(200)),
    req("✗ 403 Demote yourself", "PATCH", "/admins/<<super_admin_id>>", AD + "/{admin}", body={"role": "auditor"},
        test=expect(403, "cannot_change_own_access")),
    req("✗ 403 Deactivate yourself", "PATCH", "/admins/<<super_admin_id>>", AD + "/{admin}", body={"is_active": False},
        test=expect(403, "cannot_change_own_access")),
    req("Deactivate the new user (revokes their tokens)", "PATCH", "/admins/<<new_admin_id>>", AD + "/{admin}", body={"is_active": False}, test=expect(200)),
    req("✗ 401 The deactivated user's token no longer works", "GET", "/me", "api/admin/me", auth="new_admin_token", test=expect(401, "unauthenticated")),
])

dashboard = folder("Dashboard", [
    req("Nav badges", "GET", "/nav-badges", "api/admin/nav-badges", auth="support_token", test=expect(200)),
    req("Dashboard (default university)", "GET", "/dashboard", "api/admin/dashboard", auth="support_token", test=expect(200)),
    req("Dashboard – journey of a chosen university", "GET", "/dashboard", "api/admin/dashboard", auth="support_token",
        params={"university_id": "<<other_university_id>>"}, test=expect(200)),
    req("✗ 422 Dashboard – unknown university", "GET", "/dashboard", "api/admin/dashboard", auth="support_token",
        params={"university_id": 999999}, test=expect(422, "validation_failed")),
])

A = "api/app/v1"
activate = lambda serial, code, method="qr", device="hopp-phone-1": {"serial": f"<<{serial}>>", "code": f"<<{code}>>", "method": method, "device_id": device, "platform": "android"}
student_app = folder("Student app", [
    # Admin prepares cards for the app: a batch delivered to the seeded consignment office.
    req("Admin – create a batch for the app (saves app_batch_id)", "POST", "/batches", B,
        body={"university_id": 1, "tier_id": 1, "quantity": 5}, test=save("app_batch_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Admin – export it (saves app_download_url)", "POST", "/batches/<<app_batch_id>>/export", B + "/{batch}/export",
        body={"format": "CSV"}, test='pw.env.set("app_download_url", pw.response.body.download_url);\n' + expect(200)),
    req("Admin – download the CSV once (saves app_* card codes)", "GET", "<<app_download_url>>", B + "/{batch}/download", auth=None, raw_url=True,
        test=save_codes("app") + expect(200)),
    req("Admin – deliver to the consignment office", "POST", "/batches/<<app_batch_id>>/deliver", B + "/{batch}/deliver",
        body={"office_id": "<<office_id>>"}, test=expect(200)),
    # Student
    req("Register student (saves app_student_id)", "POST", "<<base_url>>/api/student/register", "api/student/register", auth=None, raw_url=True,
        body={"full_name": "Lina Darwish", "university_number": "2021-09-0077", "university_id": 1, "academic_year": "5th",
              "phone": "0944000777", "email": "lina@dental.com", "password": "lina-password"},
        test=save("app_student_id", "pw.response.body.student.id") + "\n" + expect(201)),
    req("✗ 422 Register – email already used", "POST", "<<base_url>>/api/student/register", "api/student/register", auth=None, raw_url=True,
        body={"full_name": "X", "university_number": "1", "university_id": 1, "academic_year": "5th", "phone": "0",
              "email": "lina@dental.com", "password": "lina-password"}, test=expect(422, "validation_failed")),
    req("Login student (saves student_token)", "POST", "<<base_url>>/api/student/login", "api/student/login", auth=None, raw_url=True,
        body={"email": "lina@dental.com", "password": "lina-password"},
        test='pw.env.set("student_token", pw.response.body.token);\n' + expect(200)),
    req("✗ 401 Login student – wrong password", "POST", "<<base_url>>/api/student/login", "api/student/login", auth=None, raw_url=True,
        body={"email": "lina@dental.com", "password": "wrong"}, test=expect(401, "invalid_credentials")),
    req("Student me", "GET", "<<base_url>>/api/student/me", "api/student/me", auth="student_token", raw_url=True, test=expect(200)),
    req("Verification status (before upload)", "GET", "<<base_url>>/" + A + "/verification", A + "/verification", auth="student_token", raw_url=True, test=expect(200)),
    req("✗ 403 Activate before verification (NOT_VERIFIED)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("app_serial_1", "app_code_1"), test=expect(403, "NOT_VERIFIED")),
    req("Upload ID document (multipart: pick an image or PDF; saves app_verification_id)", "POST", "<<base_url>>/" + A + "/verification", A + "/verification",
        auth="student_token", raw_url=True, body=multipart({"document_type": "university_card", "document": None}),
        test=save("app_verification_id", "pw.response.body.request_id") + "\n" + expect(201)),
    req("✗ 409 Upload again while pending", "POST", "<<base_url>>/" + A + "/verification", A + "/verification",
        auth="student_token", raw_url=True, body=multipart({"document_type": "university_card", "document": None}), test=expect(409, "verification_pending")),
    req("Admin – approve the student (auditor)", "POST", "/verifications/<<app_verification_id>>/decision", V + "/{verification}/decision",
        auth="auditor_token", body={"decision": "approved"}, test=expect(200)),
    req("Activate card 1 by QR", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("app_serial_1", "app_code_1"), test=expect(201)),
    req("Activate card 2 by backup code (manual)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("app_serial_2", "app_backup_2", "manual"), test=expect(201)),
    req("✗ 409 Card 1 again (USED_ALREADY)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("app_serial_1", "app_code_1"), test=expect(409, "USED_ALREADY")),
    req("✗ 422 Wrong code (CODE_INVALID)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body={"serial": "<<app_serial_3>>", "code": "WRONGCODE", "method": "qr", "device_id": "hopp-phone-1"},
        test=expect(422, "CODE_INVALID")),
    req("✗ 422 Unknown serial (same answer: CODE_INVALID)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body={"serial": "DM-999999", "code": "WRONGCODE", "method": "qr", "device_id": "hopp-phone-1"},
        test=expect(422, "CODE_INVALID")),
    req("✗ 422 Card from the disabled batch (BATCH_DISABLED)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("old_serial_1", "old_code_1"), test=expect(422, "BATCH_DISABLED")),
    req("✗ 422 Activation – missing device_id", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body={"serial": "<<app_serial_3>>", "code": "X", "method": "qr"}, test=expect(422, "validation_failed")),
    req("✗ 422 Wrong code again (4th counted failure)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body={"serial": "<<app_serial_3>>", "code": "WRONGCODE4", "method": "qr", "device_id": "hopp-phone-1"},
        test=expect(422, "CODE_INVALID")),
    req("✗ 422 Wrong code again (5th: the freeze starts)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body={"serial": "<<app_serial_3>>", "code": "WRONGCODE5", "method": "qr", "device_id": "hopp-phone-1"},
        test=expect(422, "CODE_INVALID")),
    req("✗ 429 Frozen for 15 minutes, even with the right code (RATE_LIMITED)", "POST", "<<base_url>>/" + A + "/activations", A + "/activations",
        auth="student_token", raw_url=True, body=activate("app_serial_3", "app_code_3"), test=expect(429, "RATE_LIMITED")),
    req("Verification status (verified)", "GET", "<<base_url>>/" + A + "/verification", A + "/verification", auth="student_token", raw_url=True, test=expect(200)),
    req("✗ 409 Upload after verification", "POST", "<<base_url>>/" + A + "/verification", A + "/verification",
        auth="student_token", raw_url=True, body=multipart({"document_type": "university_card", "document": None}), test=expect(409, "already_verified")),
    req("Admin – the student's credits and failed attempts", "GET", "/students/<<app_student_id>>", S + "/{student}", auth="support_token", test=expect(200)),
    req("Admin – the student's activation log", "GET", "/activation-attempts", AA, auth="support_token", params={"q": "DM-"}, test=expect(200)),
    req("Admin – fraud alerts raised by the freeze", "GET", "/fraud-alerts", FA, auth="support_token", params={"status": "open"}, test=expect(200)),
])

# ---- Phase 9: student credits, course picking, tasks (Lina from the folder above) -------------
def js(code):
    return code.strip() + "\n"

T = "<<base_url>>/" + A
student_tasks = folder("Student – credits, courses, tasks", [
    req("Register a 2nd student (stays unverified)", "POST", "<<base_url>>/api/student/register", "api/student/register", auth=None, raw_url=True,
        body={"full_name": "Rana Unverified", "university_number": "2021-09-0099", "university_id": 1, "academic_year": "5th",
              "phone": "0944000999", "email": "rana@dental.com", "password": "rana-password"}, test=expect(201)),
    req("Login 2nd student (saves student2_token)", "POST", "<<base_url>>/api/student/login", "api/student/login", auth=None, raw_url=True,
        body={"email": "rana@dental.com", "password": "rana-password"},
        test='pw.env.set("student2_token", pw.response.body.token);\n' + expect(200)),
    req("✗ 403 Credits – unverified student (not_verified)", "GET", T + "/subscriptions", A + "/subscriptions",
        auth="student2_token", raw_url=True, test=expect(403, "not_verified")),
    req("My credits (2 unassigned card credits; saves app_sub_1, app_sub_2)", "GET", T + "/subscriptions", A + "/subscriptions",
        auth="student_token", raw_url=True,
        test=js('''
const d = pw.response.body.data;
pw.env.set("app_sub_1", String(d[0].id));
pw.env.set("app_sub_2", String(d[1].id));
pw.test("both unassigned", () => { pw.expect(d[0].state).toBe("unassigned"); pw.expect(d[1].state).toBe("unassigned"); });
''') + expect(200)),
    req("Courses I can pick (saves app_course_a / app_course_b / templates)", "GET", T + "/courses/available", A + "/courses/available",
        auth="student_token", raw_url=True,
        test=js('''
const d = pw.response.body.data;
const a = d.reduce((x, y) => (y.templates.length > x.templates.length ? y : x));
const b = d.find(c => c.id !== a.id);
pw.env.set("app_course_a", String(a.id));
pw.env.set("app_course_b", String(b.id));
pw.env.set("app_tpl_1", String(a.templates[0].id));
pw.env.set("app_tpl_2", String(a.templates[1].id));
pw.env.set("app_tpl_other", String(b.templates[0].id));
''') + expect(200)),
    req("Free course of the current term (status)", "GET", T + "/free-course", A + "/free-course",
        auth="student_token", raw_url=True, test=expect(200)),
    req("✗ Choose a free course that does not exist (422, or 409 without a running term)", "PUT", T + "/free-course", A + "/free-course",
        auth="student_token", raw_url=True, body={"course_id": 999999},
        test='pw.test("409 or 422", () => { pw.expect([409, 422].includes(pw.response.status)).toBe(true); });'),
    req("✗ 422 Pick a 4th-year course (course_not_available)", "POST", T + "/subscriptions/<<app_sub_1>>/course", A + "/subscriptions/{subscription}/course",
        auth="student_token", raw_url=True, body={"course_id": "<<course_id>>"}, test=expect(422, "course_not_available")),
    req("Pick course A with credit 1", "POST", T + "/subscriptions/<<app_sub_1>>/course", A + "/subscriptions/{subscription}/course",
        auth="student_token", raw_url=True, body={"course_id": "<<app_course_a>>"}, test=expect(200)),
    req("✗ 409 Change the course of credit 1 (course_already_chosen)", "POST", T + "/subscriptions/<<app_sub_1>>/course", A + "/subscriptions/{subscription}/course",
        auth="student_token", raw_url=True, body={"course_id": "<<app_course_b>>"}, test=expect(409, "course_already_chosen")),
    req("✗ 409 Course A again with credit 2 (course_already_held)", "POST", T + "/subscriptions/<<app_sub_2>>/course", A + "/subscriptions/{subscription}/course",
        auth="student_token", raw_url=True, body={"course_id": "<<app_course_a>>"}, test=expect(409, "course_already_held")),
    req("✗ 404 Someone else's credit (Omar's, id 1)", "GET", T + "/subscriptions/1", A + "/subscriptions/{subscription}",
        auth="student_token", raw_url=True, test=expect(404, "not_found")),
    req("Credit 1 with tasks and available templates", "GET", T + "/subscriptions/<<app_sub_1>>", A + "/subscriptions/{subscription}",
        auth="student_token", raw_url=True, test=expect(200)),
    req("✗ 422 Add a task on an unassigned credit (course_not_chosen)", "POST", T + "/subscriptions/<<app_sub_2>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_1>>", "description": "Class II cavity on a lower molar", "required_patients": 1},
        test=expect(422, "course_not_chosen")),
    req("Add task A (no photos; saves app_task_id)", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_1>>", "description": "حشوة صنف ثاني على رحى سفلية", "required_patients": 1},
        test=save("app_task_id", "pw.response.body.id") + "\n" + expect(201)),
    req("✗ 409 Same template again (task_already_added)", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_1>>", "description": "Another description here", "required_patients": 1},
        test=expect(409, "task_already_added")),
    req("✗ 422 Template of another course (task_not_in_course)", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_other>>", "description": "Another description here", "required_patients": 1},
        test=expect(422, "task_not_in_course")),
    req("✗ 422 Too many patients for the template (required_patients_out_of_range)", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_2>>", "description": "Another description here", "required_patients": 99},
        test=expect(422, "required_patients_out_of_range")),
    req("✗ 422 Description too short", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True, body={"definition_id": "<<app_tpl_2>>", "description": "short", "required_patients": 1},
        test=expect(422, "validation_failed")),
    req("Add task B with photos (multipart: pick 1–5 JPEG/PNG/WebP in images[]; saves app_task_2_id)", "POST", T + "/subscriptions/<<app_sub_1>>/tasks", A + "/subscriptions/{subscription}/tasks",
        auth="student_token", raw_url=True,
        body=multipart({"definition_id": "<<app_tpl_2>>", "description": "تقليح وتنظيف كامل للفكين", "required_patients": "1", "images[]": None}),
        test=save("app_task_2_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Edit task A (description, required_patients 2)", "PATCH", T + "/tasks/<<app_task_id>>", A + "/tasks/{task}",
        auth="student_token", raw_url=True, body={"description": "حشوة صنف ثاني على رحى سفلية - مريضان", "required_patients": 2}, test=expect(200)),
    req("✗ 422 Edit task A above the template cap", "PATCH", T + "/tasks/<<app_task_id>>", A + "/tasks/{task}",
        auth="student_token", raw_url=True, body={"required_patients": 99}, test=expect(422, "required_patients_out_of_range")),
    req("Add photos to task A (multipart: pick 1–5 images in images[]; saves app_image_id)", "POST", T + "/tasks/<<app_task_id>>/images", A + "/tasks/{task}/images",
        auth="student_token", raw_url=True, body=multipart({"images[]": None}),
        test=save("app_image_id", "pw.response.body.images[0].id") + "\n" + expect(201)),
    req("✗ 422 Add photos – no file", "POST", T + "/tasks/<<app_task_id>>/images", A + "/tasks/{task}/images",
        auth="student_token", raw_url=True, body={}, test=expect(422, "validation_failed")),
    req("Remove a photo from task A", "DELETE", T + "/tasks/<<app_task_id>>/images/<<app_image_id>>", A + "/tasks/{task}/images/{image}",
        auth="student_token", raw_url=True, test=expect(200)),
    req("✗ 404 Remove a photo of someone else's task", "DELETE", T + "/tasks/1/images/1", A + "/tasks/{task}/images/{image}",
        auth="student_token", raw_url=True, test=expect(404, "not_found")),
    req("✗ 404 Edit someone else's task (Omar's, id 1)", "PATCH", T + "/tasks/1", A + "/tasks/{task}",
        auth="student_token", raw_url=True, body={"description": "Not my task at all"}, test=expect(404, "not_found")),
    req("✗ 404 Delete someone else's task (Omar's, id 1)", "DELETE", T + "/tasks/1", A + "/tasks/{task}",
        auth="student_token", raw_url=True, test=expect(404, "not_found")),
    req("Delete task B (no bookings; its photos are deleted too)", "DELETE", T + "/tasks/<<app_task_2_id>>", A + "/tasks/{task}",
        auth="student_token", raw_url=True, test=expect(200)),
    req("Credit 1 after the changes (task A stays, visible to patients)", "GET", T + "/subscriptions/<<app_sub_1>>", A + "/subscriptions/{subscription}",
        auth="student_token", raw_url=True, test=expect(200)),
    req("My credits (credit 1 active, credit 2 unassigned)", "GET", T + "/subscriptions", A + "/subscriptions",
        auth="student_token", raw_url=True, test=expect(200)),
])

# ---- Phase 10: patient app ------------------------------------------------------------------
PA = "api/app/v1/patient"
P = "<<base_url>>/" + PA
find_student = lambda name, var: req(f"Admin – find {name} (saves {var})", "GET", "/students", S, auth="support_token", params={"q": name},
                                     test=save(var, "pw.response.body.data[0].id") + "\n" + expect(200))
patient_app = folder("Patient app", [
    req("Register patient (saves patient_token)", "POST", "<<base_url>>/api/patient/register", "api/patient/register", auth=None, raw_url=True,
        body={"full_name": "Maha Patient", "age": 34, "gender": "female", "phone": "0933000444", "email": "maha@dental.com",
              "password": "maha-password", "city": "دمشق"},
        test='pw.env.set("patient_token", pw.response.body.token);\n' + expect(201)),
    req("✗ 422 Register – email already used", "POST", "<<base_url>>/api/patient/register", "api/patient/register", auth=None, raw_url=True,
        body={"full_name": "X", "age": 30, "gender": "male", "phone": "0", "email": "maha@dental.com", "password": "maha-password", "city": "X"},
        test=expect(422, "validation_failed")),
    req("Login patient (saves patient_token)", "POST", "<<base_url>>/api/patient/login", "api/patient/login", auth=None, raw_url=True,
        body={"email": "maha@dental.com", "password": "maha-password"},
        test='pw.env.set("patient_token", pw.response.body.token);\n' + expect(200)),
    req("✗ 401 Login patient – wrong password", "POST", "<<base_url>>/api/patient/login", "api/patient/login", auth=None, raw_url=True,
        body={"email": "maha@dental.com", "password": "wrong"}, test=expect(401, "invalid_credentials")),
    req("Patient me", "GET", "<<base_url>>/api/patient/me", "api/patient/me", auth="patient_token", raw_url=True, test=expect(200)),
    req("Medical conditions (checkbox list; saves condition_1, condition_2)", "GET", P + "/medical-conditions", PA + "/medical-conditions",
        auth="patient_token", raw_url=True,
        test=save("condition_1", "pw.response.body.data[0].id") + "\n" + save("condition_2", "pw.response.body.data[1].id") + "\n" + expect(200)),
    req("Profile (medical_profile_completed = false)", "GET", P + "/profile", PA + "/profile", auth="patient_token", raw_url=True,
        test=expect(200) + '\npw.test("not completed yet", () => { pw.expect(pw.response.body.medical_profile_completed).toBe(false); });'),
    req("✗ 422 Profile – condition_ids missing", "PUT", P + "/profile", PA + "/profile", auth="patient_token", raw_url=True,
        body={"full_name": "Maha Patient", "age": 34, "gender": "female", "phone": "0933000444", "city": "دمشق"}, test=expect(422, "validation_failed")),
    req("✗ 422 Profile – unknown condition", "PUT", P + "/profile", PA + "/profile", auth="patient_token", raw_url=True,
        body={"full_name": "Maha Patient", "age": 34, "gender": "female", "phone": "0933000444", "city": "دمشق", "condition_ids": [999999]},
        test=expect(422, "validation_failed")),
    req("✗ 422 Profile – age 121", "PUT", P + "/profile", PA + "/profile", auth="patient_token", raw_url=True,
        body={"full_name": "Maha Patient", "age": 121, "gender": "female", "phone": "0933000444", "city": "دمشق", "condition_ids": []},
        test=expect(422, "validation_failed")),
    req("Fill the medical form (completes the profile)", "PUT", P + "/profile", PA + "/profile", auth="patient_token", raw_url=True,
        body={"full_name": "Maha Patient", "age": 34, "gender": "female", "phone": "0933000444", "city": "دمشق",
              "condition_ids": ["<<condition_1>>", "<<condition_2>>"], "other_conditions_note": "حساسية من البنسلين"},
        test=expect(200) + '\npw.test("completed", () => { pw.expect(pw.response.body.medical_profile_completed).toBe(true); });'),
    req("Filters (cities, universities, treatments; saves filter_*)", "GET", P + "/filters", PA + "/filters", auth="patient_token", raw_url=True,
        test=js('''
const b = pw.response.body;
pw.env.set("filter_city", b.cities[0]);
pw.env.set("filter_university_id", String(b.universities[0].id));
pw.env.set("filter_treatment", b.treatments[0]);
''') + expect(200)),
    req("Doctors (newest task first; saves doctor_id)", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True,
        params={"page": 1, "page_size": 20}, test=save("doctor_id", "pw.response.body.data[0].id") + "\n" + expect(200)),
    req("Doctors in a city", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True, params={"city": "<<filter_city>>"}, test=expect(200)),
    req("Doctors of a university", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True,
        params={"university_id": "<<filter_university_id>>"}, test=expect(200)),
    req("Doctors offering a treatment", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True,
        params={"treatment": "<<filter_treatment>>"}, test=expect(200)),
    req("Doctors by name (q)", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True, params={"q": "Layla"}, test=expect(200)),
    req("✗ 422 Doctors – page_size above 50", "GET", P + "/doctors", PA + "/doctors", auth="patient_token", raw_url=True,
        params={"page_size": 51}, test=expect(422, "validation_failed")),
    req("Doctor profile (all visible tasks, all photos)", "GET", P + "/doctors/<<doctor_id>>", PA + "/doctors/{student}", auth="patient_token", raw_url=True, test=expect(200)),
    find_student("Nour Hidden", "hidden_doctor_id"),
    req("✗ 404 Doctor with a hidden card", "GET", P + "/doctors/<<hidden_doctor_id>>", PA + "/doctors/{student}", auth="patient_token", raw_url=True, test=expect(404, "not_found")),
    find_student("Rami Expired", "expired_doctor_id"),
    req("✗ 404 Doctor whose credit expired", "GET", P + "/doctors/<<expired_doctor_id>>", PA + "/doctors/{student}", auth="patient_token", raw_url=True, test=expect(404, "not_found")),
    find_student("Khaled Unverified", "unverified_doctor_id"),
    req("✗ 404 Unverified doctor", "GET", P + "/doctors/<<unverified_doctor_id>>", PA + "/doctors/{student}", auth="patient_token", raw_url=True, test=expect(404, "not_found")),
    find_student("Yara Full", "full_doctor_id"),
    req("✗ 404 Doctor whose only task is full", "GET", P + "/doctors/<<full_doctor_id>>", PA + "/doctors/{student}", auth="patient_token", raw_url=True, test=expect(404, "not_found")),
    req("✗ 401 Patient route with a student token", "GET", P + "/doctors", PA + "/doctors", auth="student_token", raw_url=True, test=expect(401, "unauthenticated")),
    req("✗ 401 Student route with a patient token", "GET", T + "/subscriptions", A + "/subscriptions", auth="patient_token", raw_url=True, test=expect(401, "unauthenticated")),
])

# ---- Phase 11: bookings --------------------------------------------------------------------
PB = PA + "/bookings"
PBU = "<<base_url>>/" + PB
SB = A + "/bookings"
SBU = T + "/bookings"
def login(who, path, email, password, var):
    return req(f"Login {who} (saves {var})", "POST", f"<<base_url>>/api/{path}/login", f"api/{path}/login", auth=None, raw_url=True,
               body={"email": email, "password": password}, test=f'pw.env.set("{var}", pw.response.body.token);\n' + expect(200))
def book(name, token, task_var, test, headers=None):
    return req(name, "POST", PBU, PB, auth=token, raw_url=True, body={"task_id": f"<<{task_var}>>"}, headers=headers, test=test)
def first_task(who, token, var):
    return [
        req(f"{who} – my credits (saves {var}_sub)", "GET", T + "/subscriptions", A + "/subscriptions", auth=token, raw_url=True,
            test=save(f"{var}_sub", "pw.response.body.data[0].id") + "\n" + expect(200)),
        req(f"{who} – credit detail (saves {var})", "GET", T + f"/subscriptions/<<{var}_sub>>", A + "/subscriptions/{subscription}", auth=token, raw_url=True,
            test=save(var, "pw.response.body.tasks[0].id") + "\n" + expect(200)),
    ]
phone_is = lambda path, null: f'pw.test("phone {"hidden" if null else "shown"}", () => {{ pw.expect(pw.response.body.{path} === null).toBe({"true" if null else "false"}); }});'

patient_bookings = folder("Patient bookings", [
    req("Register a patient without the medical form (saves noform_token)", "POST", "<<base_url>>/api/patient/register", "api/patient/register", auth=None, raw_url=True,
        body={"full_name": "No Form", "age": 40, "gender": "male", "phone": "0933000555", "email": "noform@dental.com", "password": "noform-password", "city": "دمشق"},
        test='pw.env.set("noform_token", pw.response.body.token);\n' + expect(201)),
    book("✗ 422 Book without the medical form (medical_profile_required)", "noform_token", "app_task_id", expect(422, "medical_profile_required")),
    book("Maha books Lina's task A (Idempotency-Key; saves booking_id)", "patient_token", "app_task_id",
         save("booking_id", "pw.response.body.id") + "\n" + expect(201) + "\n" + phone_is("doctor.phone", True),
         headers={"Idempotency-Key": "book-hopp-0001"}),
    book("Same request, same key → replayed, no second booking", "patient_token", "app_task_id",
         expect(201) + '\npw.test("replayed", () => { pw.expect(pw.response.headers.find(h => h.key.toLowerCase() === "idempotent-replayed").value).toBe("true"); });',
         headers={"Idempotency-Key": "book-hopp-0001"}),
    book("✗ 409 A second active booking (active_booking_exists)", "patient_token", "app_task_id", expect(409, "active_booking_exists")),
    req("Register Ziad (saves ziad_token)", "POST", "<<base_url>>/api/patient/register", "api/patient/register", auth=None, raw_url=True,
        body={"full_name": "Ziad Patient", "age": 33, "gender": "male", "phone": "0933000666", "email": "ziad@dental.com", "password": "ziad-password", "city": "دمشق"},
        test='pw.env.set("ziad_token", pw.response.body.token);\n' + expect(201)),
    req("Ziad fills the medical form", "PUT", P + "/profile", PA + "/profile", auth="ziad_token", raw_url=True,
        body={"full_name": "Ziad Patient", "age": 33, "gender": "male", "phone": "0933000666", "city": "دمشق", "condition_ids": []}, test=expect(200)),
    login("seeded doctor Nour (card hidden)", "student", "doctor.hidden@dental.com", "student12345", "nour_token"),
    *first_task("Nour", "nour_token", "hidden_task_id"),
    book("✗ 404 Book a hidden doctor's task (task_not_found)", "ziad_token", "hidden_task_id", expect(404, "task_not_found")),
    login("seeded doctor Yara (only seat taken)", "student", "doctor.full@dental.com", "student12345", "yara_token"),
    *first_task("Yara", "yara_token", "full_task_id"),
    book("✗ 409 Book a task with no free seat (task_unavailable)", "ziad_token", "full_task_id", expect(409, "task_unavailable")),
    req("My bookings (Maha)", "GET", PBU, PB, auth="patient_token", raw_url=True, params={"page": 1}, test=expect(200)),
    req("My bookings – pending only", "GET", PBU, PB, auth="patient_token", raw_url=True, params={"status": "pending"}, test=expect(200)),
    req("Booking detail (pending: seconds_left, no phone)", "GET", PBU + "/<<booking_id>>", PB + "/{booking}", auth="patient_token", raw_url=True,
        test=expect(200) + "\n" + phone_is("doctor.phone", True)),
    login("seeded patient Huda", "patient", "patient@dental.com", "patient12345", "huda_token"),
    req("✗ 404 Another patient's booking", "GET", PBU + "/<<booking_id>>", PB + "/{booking}", auth="huda_token", raw_url=True, test=expect(404, "not_found")),
    req("✗ 422 Cancel without a reason", "POST", PBU + "/<<booking_id>>/cancel", PB + "/{booking}/cancel", auth="patient_token", raw_url=True,
        body={}, test=expect(422, "validation_failed")),
    req("✗ 409 Report a pending booking (invalid_booking_state)", "POST", PBU + "/<<booking_id>>/report", PB + "/{booking}/report", auth="patient_token", raw_url=True,
        body={"type": "student_unreachable", "note": "لا يرد على الهاتف"}, test=expect(409, "invalid_booking_state")),
])

student_bookings = folder("Student bookings", [
    req("Lina's inbox (counts per status in meta)", "GET", SBU, SB, auth="student_token", raw_url=True, params={"page": 1}, test=expect(200)),
    req("Lina's inbox – pending only", "GET", SBU, SB, auth="student_token", raw_url=True, params={"status": "pending"}, test=expect(200)),
    login("seeded doctor Omar", "student", "omar.student@dental.com", "student12345", "omar_token"),
    req("✗ 404 Omar accepts Lina's booking", "POST", SBU + "/<<booking_id>>/accept", SB + "/{booking}/accept", auth="omar_token", raw_url=True, test=expect(404, "not_found")),
    req("✗ 409 Complete a pending booking (invalid_booking_state)", "POST", SBU + "/<<booking_id>>/complete", SB + "/{booking}/complete", auth="student_token", raw_url=True,
        test=expect(409, "invalid_booking_state")),
    req("✗ 409 Student cancels a pending booking (only accepted ones)", "POST", SBU + "/<<booking_id>>/cancel", SB + "/{booking}/cancel", auth="student_token", raw_url=True,
        body={"reason": "لا أستطيع الحضور"}, test=expect(409, "invalid_booking_state")),
    req("Accept (the patient's phone appears)", "POST", SBU + "/<<booking_id>>/accept", SB + "/{booking}/accept", auth="student_token", raw_url=True,
        test=expect(200) + "\n" + phone_is("patient.phone", False)),
    req("✗ 409 Accept again", "POST", SBU + "/<<booking_id>>/accept", SB + "/{booking}/accept", auth="student_token", raw_url=True, test=expect(409, "invalid_booking_state")),
    req("Patient sees the doctor's phone now", "GET", PBU + "/<<booking_id>>", PB + "/{booking}", auth="patient_token", raw_url=True,
        test=expect(200) + "\n" + phone_is("doctor.phone", False)),
    req("Patient reports the accepted booking", "POST", PBU + "/<<booking_id>>/report", PB + "/{booking}/report", auth="patient_token", raw_url=True,
        body={"type": "student_unreachable", "note": "تأخر الطالب عن الموعد ولم يرد على الهاتف"}, test=expect(201)),
    req("✗ 409 A second open report (report_already_open)", "POST", PBU + "/<<booking_id>>/report", PB + "/{booking}/report", auth="patient_token", raw_url=True,
        body={"type": "other", "note": "مرة أخرى"}, test=expect(409, "report_already_open")),
    req("Complete (accepted → done)", "POST", SBU + "/<<booking_id>>/complete", SB + "/{booking}/complete", auth="student_token", raw_url=True, test=expect(200)),
    req("✗ 409 Patient cancels a done booking", "POST", PBU + "/<<booking_id>>/cancel", PB + "/{booking}/cancel", auth="patient_token", raw_url=True,
        body={"reason": "تغيير الموعد"}, test=expect(409, "invalid_booking_state")),
    # chain 2: book -> student rejects
    book("Chain 2 – Maha books again (saves booking2_id)", "patient_token", "app_task_id", save("booking2_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Chain 2 – reject with a reason", "POST", SBU + "/<<booking2_id>>/reject", SB + "/{booking}/reject", auth="student_token", raw_url=True,
        body={"reason": "الحالة لا تناسب متطلبات المقرر"}, test=expect(200)),
    req("✗ 422 Reject without a reason", "POST", SBU + "/<<booking2_id>>/reject", SB + "/{booking}/reject", auth="student_token", raw_url=True,
        body={}, test=expect(422, "validation_failed")),
    req("Chain 2 – the patient sees the rejection reason", "GET", PBU + "/<<booking2_id>>", PB + "/{booking}", auth="patient_token", raw_url=True, test=expect(200)),
    # chain 3: book -> patient cancels
    book("Chain 3 – Maha books again (saves booking3_id)", "patient_token", "app_task_id", save("booking3_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Chain 3 – the patient cancels (1 this month)", "POST", PBU + "/<<booking3_id>>/cancel", PB + "/{booking}/cancel", auth="patient_token", raw_url=True,
        body={"reason": "ظرف طارئ"}, test=expect(200)),
    # chain 4: accepted -> the student cancels (never counts against the patient)
    book("Chain 4 – Maha books again (saves booking4_id)", "patient_token", "app_task_id", save("booking4_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Chain 4 – accept", "POST", SBU + "/<<booking4_id>>/accept", SB + "/{booking}/accept", auth="student_token", raw_url=True, test=expect(200)),
    req("Chain 4 – the student cancels a confirmed booking", "POST", SBU + "/<<booking4_id>>/cancel", SB + "/{booking}/cancel", auth="student_token", raw_url=True,
        body={"reason": "مرض مفاجئ"}, test=expect(200)),
    req("Maha's history (still 1 cancellation this month)", "GET", PBU, PB, auth="patient_token", raw_url=True,
        test=expect(200) + '\npw.test("1 own cancellation", () => { pw.expect(pw.response.body.meta.cancellations_this_month).toBe(1); });'),
    # the monthly limit
    login("seeded patient Rana (2 cancellations this month)", "patient", "patient.cancels@dental.com", "patient12345", "rana_patient_token"),
    book("Rana books Lina's task A (saves booking5_id)", "rana_patient_token", "app_task_id", save("booking5_id", "pw.response.body.id") + "\n" + expect(201)),
    req("Rana cancels: 3rd this month → blocked until the 1st", "POST", PBU + "/<<booking5_id>>/cancel", PB + "/{booking}/cancel", auth="rana_patient_token", raw_url=True,
        body={"reason": "ظرف طارئ"},
        test=expect(200) + '\npw.test("blocked", () => { pw.expect(pw.response.body.booking_blocked_until === null).toBe(false); });'),
    book("✗ 403 Rana books again (booking_blocked)", "rana_patient_token", "app_task_id", expect(403, "booking_blocked")),
    req("Admin – patients list shows Rana at 3/3", "GET", "/patients", "api/admin/patients", auth="support_token", params={"q": "Rana"}, test=expect(200)),
    req("Admin – patient stats (active = accepted + pending not past 48 h)", "GET", "/patients/stats", "api/admin/patients/stats", auth="support_token", test=expect(200)),
    req("Admin – Lina's booking summary", "GET", "/students/<<app_student_id>>", S + "/{student}", auth="support_token", test=expect(200)),
])

# ---- Phase 12: sessions (throwaway tokens, at the end so the other folders keep theirs) -----------
def session_chain(app, path, email, password, me_path):
    var1, var2, var3 = f"{app}_s1", f"{app}_s2", f"{app}_s3"
    base = f"<<base_url>>/api/{path}"
    def auth(var, route_method, route, url, test, name):
        return req(name, route_method, url, route, auth=var, raw_url=True, test=test)
    return [
        login(f"{app} – session 1", path, email, password, var1),
        login(f"{app} – session 2", path, email, password, var2),
        login(f"{app} – session 3", path, email, password, var3),
        auth(var1, "POST", f"api/{path}/logout", base + "/logout", expect(200), f"{app} – log out session 1"),
        auth(var1, "GET", me_path, f"<<base_url>>/{me_path}", expect(401, "unauthenticated"), f"✗ 401 {app} – session 1 no longer works"),
        auth(var2, "GET", me_path, f"<<base_url>>/{me_path}", expect(200), f"{app} – session 2 still works"),
        auth(var2, "POST", f"api/{path}/logout-all", base + "/logout-all", expect(200), f"{app} – log out everywhere"),
        auth(var3, "GET", me_path, f"<<base_url>>/{me_path}", expect(401, "unauthenticated"), f"✗ 401 {app} – session 3 was revoked too"),
    ]

PW, CT = "api/app/v1/patient/waitlist", "api/admin/contacts"
waitlist = folder("Waiting list and contacts (docs/waitlist_rules.md)", [
    req("My turn", "GET", "<<base_url>>/api/app/v1/patient/waitlist", PW, auth="patient_token", raw_url=True, test=expect(200)),
    req("✗ 422 Take a turn – no WhatsApp consent", "POST", "<<base_url>>/api/app/v1/patient/waitlist", PW, auth="patient_token", raw_url=True,
        body={"treatment": "معالجة لبية", "city": "حمص", "whatsapp_consent": False}, test=expect(422, "whatsapp_consent_required")),
    req("✗ 404 Confirm – not my turn", "POST", "<<base_url>>/api/app/v1/patient/waitlist/999999/confirm", PW + "/{entry}/confirm", auth="patient_token",
        raw_url=True, body={}, test=expect(404, "not_found")),
    req("✗ 404 Leave – not my turn", "DELETE", "<<base_url>>/api/app/v1/patient/waitlist/999999", PW + "/{entry}", auth="patient_token",
        raw_url=True, test=expect(404, "not_found")),
    req("Whom to contact (open_count)", "GET", "/contacts", CT, auth="support_token", params={"status": "open"},
        test='if (pw.response.body.data.length) pw.env.set("contact_id", String(pw.response.body.data[0].id));\n' + expect(200)),
    req("Mark contacted (starts the 24 hours of an offered seat)", "POST", "/contacts/<<contact_id>>/done", CT + "/{contact}/done",
        auth="support_token", body={}, test=expect(200)),
    req("✗ 409 Mark contacted again", "POST", "/contacts/<<contact_id>>/done", CT + "/{contact}/done",
        auth="support_token", body={}, test=expect(409, "contact_already_done")),
])

moderation = folder("Photo moderation", [
    req("✗ 422 Remove a task photo – reason missing", "DELETE", "/task-images/1", "api/admin/task-images/{taskImage}",
        auth="support_token", body={}, test=expect(422, "validation_failed")),
    req("Remove a task photo (seeded photo #1 of Layla's task; audited)", "DELETE", "/task-images/1", "api/admin/task-images/{taskImage}",
        auth="support_token", body={"reason": "صورة غير مناسبة: يظهر وجه المريض"}, test=expect(200)),
    req("✗ 404 Remove it again", "DELETE", "/task-images/1", "api/admin/task-images/{taskImage}",
        auth="support_token", body={"reason": "مرة أخرى"}, test=expect(404, "not_found")),
])

mfa = folder("Admin MFA (off locally – docs/mfa.md)", [
    req("MFA setup – secret + otpauth URI (support; nothing changes until confirmed)", "POST", "/mfa/setup", "api/admin/mfa/setup",
        auth="support_token", test=expect(200)),
    req("✗ 422 MFA confirm – wrong code (a real code comes from an authenticator app)", "POST", "/mfa/confirm", "api/admin/mfa/confirm",
        auth="support_token", body={"code": "000000"}, test=expect(422, "mfa_code_invalid")),
    req("✗ 409 Disable MFA – not enabled", "DELETE", "/mfa", "api/admin/mfa", auth="support_token", body={"code": "000000"}, test=expect(409, "mfa_not_enabled")),
    req("✗ 401 Second login step – unknown challenge", "POST", "/login/mfa", "api/admin/login/mfa", auth=None,
        body={"challenge": "not-a-real-challenge", "code": "123456"}, test=expect(401, "mfa_challenge_invalid")),
    req("✗ 422 Reset MFA – reason missing", "POST", "/admins/<<new_admin_id>>/mfa/reset", "api/admin/admins/{admin}/mfa/reset",
        body={}, test=expect(422, "validation_failed")),
    req("Reset another admin's MFA (super admin; revokes their tokens)", "POST", "/admins/<<new_admin_id>>/mfa/reset", "api/admin/admins/{admin}/mfa/reset",
        body={"reason": "Lost phone – ticket ZD-5012"}, test=expect(200)),
    req("✗ 403 Reset MFA – as support", "POST", "/admins/<<new_admin_id>>/mfa/reset", "api/admin/admins/{admin}/mfa/reset",
        auth="support_token", body={"reason": "Not allowed"}, test=expect(403, "forbidden")),
])

sessions = folder("Sessions (logout)", [
    req("Patient me", "GET", "<<base_url>>/api/patient/me", "api/patient/me", auth="patient_token", raw_url=True, test=expect(200)),
    *session_chain("admin", "admin", "support@dental.com", "admin12345", "api/admin/me"),
    *session_chain("student", "student", "lina@dental.com", "lina-password", "api/student/me"),
    *session_chain("patient", "patient", "maha@dental.com", "maha-password", "api/patient/me"),
])

collection = [{
    "v": 1,
    "name": "Dental Platform API",
    "folders": [auth, universities, academic_years, terms, courses, tiers, offices, batches, cards, verifications, students, patients,
                monitoring, panel_users, dashboard, student_app, student_tasks, patient_app,
                patient_bookings, student_bookings, waitlist, moderation, mfa, sessions],
    "requests": [],
}]

with open(os.path.join(PROJECT, "docs", "hoppscotch_collection.json"), "w", encoding="utf-8") as f:
    json.dump(collection, f, ensure_ascii=False, indent=2)
    f.write("\n")

# ---- coverage check against the real route table -------------------------------------
routes = []
for path in ("api/admin", "api/app", "api/student", "api/patient"):
    routes += json.loads(subprocess.run(["php", "artisan", "route:list", f"--path={path}", "--json"], cwd=PROJECT,
                                        capture_output=True, text=True, check=True).stdout)
expected = {(m, r["uri"]) for r in routes for m in r["method"].split("|") if m != "HEAD"}
missing, unknown = sorted(expected - covered), sorted(covered - expected)
count = sum(len(f["requests"]) for f in collection[0]["folders"])
print(f"{count} requests in {len(collection[0]['folders'])} folders; {len(expected)} routes (admin + student + patient); missing {len(missing)}; unknown {len(unknown)}")
for m in missing:
    print("MISSING", *m)
for u in unknown:
    print("UNKNOWN", *u)
sys.exit(1 if missing or unknown else 0)
