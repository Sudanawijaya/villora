import asyncio
import json

import httpx
import pytest

import main

payload = {"intent": "faq", "language": "id", "terms": ["spa"],
           "sources": [{"id": "v1", "title": "Spa", "text": "Buka pukul 09.00."}]}
auth = {"Authorization": "Bearer example"}


def post(data, headers=auth):
    async def request():
        transport = httpx.ASGITransport(app=main.app)
        async with httpx.AsyncClient(transport=transport, base_url="http://test") as client:
            return await client.post("/answer", json=data, headers=headers)
    return asyncio.run(request())


@pytest.fixture(autouse=True)
def setup(monkeypatch):
    monkeypatch.setenv("CONCIERGE_TOKEN", "example")
    monkeypatch.setenv("CONCIERGE_PROVIDER", "simulator")


def test_boundary():
    assert post(payload, {}).status_code == 401
    for extra in [{"sql": "x"}, {"sources": []}, {"sources": payload["sources"] * 6}]:
        assert post(payload | extra).status_code == 422
    assert post(payload).json()["excerpt"] == "Buka pukul 09.00."


@pytest.mark.parametrize("source,text,status", [
    ("v1", "Buka pukul 09.00.", 200), ("v2", "Buka pukul 09.00.", 503), ("v1", "Gratis", 503),
])
def test_references(monkeypatch, source, text, status):
    async def mock(ctx):
        return main.Selection(source_id=source, excerpt=text), 25

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setattr(main, "gemini", mock)
    assert post(payload).status_code == status


def test_adapter_without_live_credentials(monkeypatch):
    async def respond(self, url, *, headers, json):
        assert url.endswith("gemini-test:generateContent")
        assert headers["x-goog-api-key"] == "fixture"
        assert json["generationConfig"]["responseMimeType"] == "application/json"
        return httpx.Response(200, request=httpx.Request("POST", url), json=result)

    result = {"candidates": [{"content": {"parts": [{"text": json.dumps({
        "source_id": "v1", "excerpt": "Buka pukul 09.00."})}]}}],
        "usageMetadata": {"totalTokenCount": 81}}
    monkeypatch.setenv("GEMINI_API_KEY", "fixture")
    monkeypatch.setenv("GEMINI_MODEL", "gemini-test")
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    choice, tokens = asyncio.run(main.gemini(main.Context(**payload)))
    assert tokens == 81 and choice.source_id == "v1"


def test_owner_summary_accepts_only_scoped_input():
    data = dict(payload, intent="owner_report", terms=["occupancy"],
                sources=[dict(id="report-occupancy-0", title="Occupancy", text="3 / 5")])
    assert post(data).json()["excerpt"] == "3 / 5"
    assert post(dict(data, guests=["private"])).status_code == 422
