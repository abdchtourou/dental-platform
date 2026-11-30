#!/usr/bin/env python3
"""Fails (exit 1) if docs/openapi.json is missing any API route from `php artisan route:list`,
lists a route that no longer exists, or loses the three security schemes / tag groups.

    php artisan api:spec && python3 docs/tools/check_openapi.py
"""
import json, os, subprocess, sys

PROJECT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))
spec = json.load(open(os.path.join(PROJECT, "docs", "openapi.json"), encoding="utf-8"))
routes = json.loads(subprocess.run(["php", "artisan", "route:list", "--path=api", "--json"], cwd=PROJECT,
                                   capture_output=True, text=True, check=True).stdout)

expected = set()
guards = {}
for r in routes:
    if not r["uri"].startswith("api/"):  # --path is a substring filter (e.g. docs/api in local)
        continue
    path = "/" + r["uri"][len("api/"):]
    mw = " ".join(r.get("middleware") or [])
    guard = next((g for g in ("admin", "student", "patient") if f"Authenticate:{g}" in mw or f"auth:{g}" in mw), None)
    for m in r["method"].split("|"):
        if m != "HEAD":
            expected.add((m.lower(), path))
            guards[(m.lower(), path)] = guard

documented = {(m, p) for p, item in spec["paths"].items() for m in item if m in ("get", "post", "put", "patch", "delete")}
missing, stale = sorted(expected - documented), sorted(documented - expected)

problems = [f"MISSING {m.upper()} {p}" for m, p in missing] + [f"STALE {m.upper()} {p}" for m, p in stale]
for key, guard in guards.items():
    if key in documented:
        security = spec["paths"][key[1]][key[0]].get("security", [])
        want = [{f"{guard}Bearer": []}] if guard else []
        if security != want:
            problems.append(f"SECURITY {key[0].upper()} {key[1]}: {security} != {want}")
if sorted(spec.get("components", {}).get("securitySchemes", {})) != ["adminBearer", "patientBearer", "studentBearer"]:
    problems.append("security schemes changed")
if [g["name"] for g in spec.get("x-tagGroups", [])] != ["Admin", "Student app", "Patient app"]:
    problems.append("tag groups changed")
if not spec.get("openapi", "").startswith("3.1"):
    problems.append("not OpenAPI 3.1")

print(f"{len(documented)} operations documented, {len(expected)} API routes; {len(problems)} problem(s)")
for p in problems:
    print(p)
sys.exit(1 if problems else 0)
