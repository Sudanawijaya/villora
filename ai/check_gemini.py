"""Explicit live smoke test: two synthetic requests; never echo credentials."""
import asyncio
import os
import sys

from fastapi import HTTPException

from main import Context, answer, health


async def check():
    if os.getenv("CONCIERGE_PROVIDER") != "gemini" or not health()["configured"]:
        print("Gemini belum dikonfigurasi.")
        return 1
    token = os.getenv("CONCIERGE_TOKEN")
    if not token:
        print("Token layanan belum tersedia.")
        return 1
    ok = True
    for intent, language, source in [
        ("arrival", "id", "Check-in 14.00 WITA."),
        ("owner_report", "en", "Occupied / sellable nights: 3 / 5."),
    ]:
        ctx = Context(intent=intent, language=language, terms=["check-in" if intent == "arrival" else "occupancy"],
                      sources=[{"id": "smoke", "title": "Synthetic fixture", "text": source}])
        try:
            result = await answer(ctx, f"Bearer {token}")
            if result["model"] != "gemini" or result["excerpt"] != source:
                raise HTTPException(503, {"code": "invalid_source"})
            print(f"OK {intent}: {result['model_version']} ({result['tokens']} token)")
        except HTTPException as exc:
            ok = False
            code = exc.detail.get("code", "unavailable") if isinstance(exc.detail, dict) else "unavailable"
            print(f"FAIL {intent}: {code}")
            if code in ("credential", "configuration", "quota", "model_request", "timeout", "unavailable"):
                break
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(asyncio.run(check()))
