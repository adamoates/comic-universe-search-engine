#!/usr/bin/env python3
"""Feature manifests for the automated build pipeline (see docs/features/README.md).

    python3 scripts/feature_manifest.py validate docs/features/<slug>/manifest.json

Exits 0 when the manifest is valid and prints one problem per line otherwise.
The PM tool (pm.py) imports this module for the same rules and for routing.
"""
import json
import os
import re
import sys

# Which Hermes profile builds a ticket. Lessons from the Laravel build:
# the local model does well on small single-area tickets and stalls on
# infrastructure and cross-cutting work, so those go to Claude Sonnet.
KINDS = {
    "backend": "engineer",
    "data": "data-engineer",
    "frontend": "frontend-engineer",
    "infra": "architect",
    "fullstack": "architect",
}
SIZES = ("s", "m", "l")
REVIEWER = "architect"          # checklist review on Claude Sonnet
REVIEWER_FOR_ARCHITECT = "reviewer"  # never let a profile review its own ticket
SLUG = re.compile(r"^[a-z0-9]+(-[a-z0-9]+)*$")
TICKET_ID = re.compile(r"^[A-Z][0-9]+[a-z]?$")
METHODS = ("GET", "POST", "PUT", "PATCH", "DELETE")
MAX_TICKETS = 12


def route(ticket):
    """Profile for a ticket: an explicit assignee, else large tickets to the architect, else by kind."""
    if ticket.get("assignee"):
        return ticket["assignee"]
    if ticket.get("size") == "l":
        return "architect"
    return KINDS[ticket["kind"]]


def reviewer_for(ticket):
    return REVIEWER_FOR_ARCHITECT if route(ticket) == REVIEWER else REVIEWER


def _cycle(tickets):
    seen, stack = set(), set()

    def visit(t):
        if t in stack:
            return True
        if t in seen:
            return False
        stack.add(t)
        bad = any(visit(d) for d in tickets[t].get("deps", []) if d in tickets)
        stack.discard(t)
        seen.add(t)
        return bad

    return any(visit(t) for t in tickets)


def validate(manifest, repo_root=None, path=None):
    """Return a list of problems (empty when valid)."""
    problems = []
    m = manifest
    if not isinstance(m, dict):
        return ["manifest must be a JSON object"]

    slug = m.get("slug")
    if not isinstance(slug, str) or not SLUG.match(slug):
        problems.append("slug: required, kebab-case (a-z, 0-9, dashes)")
    elif path and os.path.basename(os.path.dirname(os.path.abspath(path))) != slug:
        problems.append(f"slug: '{slug}' must match its folder name")

    for key in ("title", "spec", "plan"):
        if not isinstance(m.get(key), str) or not m[key].strip():
            problems.append(f"{key}: required string")
        elif key in ("spec", "plan") and repo_root and not os.path.exists(os.path.join(repo_root, m[key])):
            problems.append(f"{key}: file {m[key]} does not exist")

    tickets = m.get("tickets")
    if not isinstance(tickets, dict) or not tickets:
        problems.append("tickets: required, a non-empty object keyed by ticket id")
        tickets = {}
    if len(tickets) > MAX_TICKETS:
        problems.append(f"tickets: at most {MAX_TICKETS} per feature; split the feature")

    for tid, t in tickets.items():
        where = f"tickets.{tid}"
        if not TICKET_ID.match(tid):
            problems.append(f"{where}: id must look like F1, F2, F3a")
        if not isinstance(t, dict):
            problems.append(f"{where}: must be an object")
            continue
        if not isinstance(t.get("title"), str) or not t["title"].strip():
            problems.append(f"{where}.title: required string")
        if t.get("kind") not in KINDS:
            problems.append(f"{where}.kind: one of {', '.join(KINDS)}")
        if t.get("size", "m") not in SIZES:
            problems.append(f"{where}.size: one of {', '.join(SIZES)}")
        deps = t.get("deps", [])
        if not isinstance(deps, list) or any(d not in tickets for d in deps):
            problems.append(f"{where}.deps: must list ticket ids from this manifest")
        if tid in deps:
            problems.append(f"{where}.deps: a ticket cannot depend on itself")
        if "frontend" in t and not isinstance(t["frontend"], bool):
            problems.append(f"{where}.frontend: true or false")

    if tickets and _cycle({k: v for k, v in tickets.items() if isinstance(v, dict)}):
        problems.append("tickets: dependency cycle")

    smoke = m.get("smoke", [])
    if not isinstance(smoke, list):
        problems.append("smoke: must be a list")
        smoke = []
    if tickets and not smoke:
        problems.append("smoke: add at least one live check for the feature's endpoints or pages")
    for i, c in enumerate(smoke):
        where = f"smoke[{i}]"
        if not isinstance(c, dict):
            problems.append(f"{where}: must be an object")
            continue
        if not isinstance(c.get("name"), str):
            problems.append(f"{where}.name: required string")
        if c.get("method", "GET") not in METHODS:
            problems.append(f"{where}.method: one of {', '.join(METHODS)}")
        if not isinstance(c.get("path"), str) or not c["path"].startswith("/"):
            problems.append(f"{where}.path: required, starts with /")
        status = c.get("status")
        if not (isinstance(status, int) or (isinstance(status, list) and status and all(isinstance(s, int) for s in status))):
            problems.append(f"{where}.status: an HTTP status code or a list of them")
        if c.get("ticket") not in tickets:
            problems.append(f"{where}.ticket: required, the id of the ticket that makes this check pass")

    return problems


def load(path):
    with open(path) as f:
        return json.load(f)


def main(argv):
    if len(argv) != 3 or argv[1] != "validate":
        print(__doc__.strip())
        return 2
    path = argv[2]
    repo_root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    try:
        manifest = load(path)
    except (OSError, ValueError) as e:
        print(f"cannot read {path}: {e}")
        return 1
    problems = validate(manifest, repo_root, path)
    for p in problems:
        print(p)
    if not problems:
        tickets = manifest["tickets"]
        for tid, t in tickets.items():
            print(f"ok {tid:4} {route(t):18} review:{reviewer_for(t):10} {t['title']}")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
