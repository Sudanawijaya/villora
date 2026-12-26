"""Explicit live smoke test: two synthetic requests; never echo credentials."""
import asyncio
import os
import sys

import httpx
from fastapi import HTTPException

from main import API_BASE, Context, answer, health, model_name, provider_error, valid_key, valid_model


async def check_model(key, model):
    try:
        async with httpx.AsyncClient(timeout=10, trust_env=False) as client:
            response = await client.get(f"{API_BASE}/models/{model}", headers={"x-goog-api-key": key})
        content_type = response.headers.get("content-type", "").lower()
        kind = "json" if "json" in content_type else "html" if "html" in content_type else "other"
        print(f"MODEL CHECK: HTTP {response.status_code} ({kind})")
        if not response.is_success:
            print(f"FAIL model: {provider_error(response)}")
            return False
        if "generateContent" not in response.json().get("supportedGenerationMethods", []):
            print("FAIL model: generateContent tidak didukung")
            return False
        return True
    except (httpx.TimeoutException, TimeoutError):
        print("FAIL model: timeout")
    except httpx.HTTPError:
        print("FAIL model: unavailable")
    except (ValueError, TypeError, AttributeError):
        print("FAIL model: invalid_response")
    return False


async def check():
    if os.getenv("CONCIERGE_PROVIDER") != "gemini":
        print("Gemini belum dikonfigurasi.")
        return 1
    key = os.getenv("GEMINI_API_KEY", "").strip()
    print(f"KEY LENGTH: {len(key)}")
    if not valid_key(key):
        print("FAIL key: API key tidak lengkap atau format tidak valid. Gunakan -Gemini -Clipboard.")
        return 1
    model = model_name()
    if not valid_model(model) or not health()["configured"]:
        print("FAIL model: configuration")
        return 1
    print(f"MODEL: {model}")
    token = os.getenv("CONCIERGE_TOKEN")
    if not token:
        print("Token layanan belum tersedia.")
        return 1
    if not await check_model(key, model):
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
