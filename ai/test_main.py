import asyncio
import json

import httpx
import pytest

import main

payload = {"intent": "faq", "language": "id", "terms": ["spa"],
           "sources": [{"id": "v1", "title": "Spa", "text": "Buka pukul 09.00."}]}
auth = {"Authorization": "Bearer example"}
FIXTURE_KEY = "not-a-real-google-key-fixture"


def post(data, headers=auth):
    async def request():
        transport = httpx.ASGITransport(app=main.app)
        async with httpx.AsyncClient(transport=transport, base_url="http://test") as client:
            return await client.request("POST", "/answer", json=data, headers=headers)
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
        return main.Selection(source_id=source, excerpt=text), 25, "gemini-test"

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setattr(main, "gemini", mock)
    assert post(payload).status_code == status


def test_adapter_without_live_credentials(monkeypatch):
    async def respond(self, url, *, headers, json):
        assert url.endswith("gemini-test:generateContent")
        assert headers["x-goog-api-key"] == FIXTURE_KEY
        assert json["generationConfig"]["responseMimeType"] == "application/json"
        return httpx.Response(200, request=httpx.Request("POST", url), json=result)

    result = {"candidates": [{"content": {"parts": [{"text": json.dumps({
        "source_id": "v1", "excerpt": "Buka pukul 09.00."})}]}}],
        "usageMetadata": {"totalTokenCount": 81}}
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.setenv("GEMINI_MODEL", "gemini-test")
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    choice, tokens, version = asyncio.run(main.gemini(main.Context(**payload)))
    assert tokens == 81 and choice.source_id == "v1" and version == "gemini-test"


def test_owner_summary_accepts_only_scoped_input():
    data = dict(payload, intent="owner_report", terms=["occupancy"],
                sources=[dict(id="report-occupancy-0", title="Occupancy", text="3 / 5")])
    assert post(data).json()["excerpt"] == "3 / 5"
    assert post(dict(data, guests=["private"])).status_code == 422


@pytest.mark.parametrize("http_status,code", [(401,"credential"), (403,"credential"), (400,"model_request"),
                                               (404,"model_request"), (429,"quota"), (502,"unavailable")])
def test_provider_failures_are_sanitized(monkeypatch, http_status, code):
    async def respond(self, url, **kwargs):
        return httpx.Response(http_status, request=httpx.Request("POST", url),
                              json={"error": "fixture-key private provider payload"})

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    response = post(payload)
    assert response.status_code == 503
    assert response.json() == {"detail":{"code":code}}
    assert "fixture-key" not in response.text


def test_missing_key_does_not_make_a_request(monkeypatch):
    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.delenv("GEMINI_API_KEY", raising=False)
    assert not main.health()["configured"]
    assert post(payload).json() == {"detail":{"code":"configuration"}}


def test_default_model_and_thought_parts(monkeypatch):
    async def respond(self, url, *, headers, json):
        assert url.endswith(main.DEFAULT_MODEL + ":generateContent")
        assert json["generationConfig"]["thinkingConfig"]["thinkingLevel"] == "MINIMAL"
        assert "tools" not in json
        assert FIXTURE_KEY not in str(json)
        assert "temperature" not in json["generationConfig"]
        return httpx.Response(200, request=httpx.Request("POST", url), json={
            "modelVersion": main.DEFAULT_MODEL,
            "candidates":[{"finishReason":"STOP","content":{"parts":[
                {"thought":True,"text":"ignore"},
                {"text":'{"source_id":"v1","excerpt":"Buka pukul 09.00."}'}
            ]}}]
        })

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.delenv("GEMINI_MODEL", raising=False)
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    result = post(payload)
    assert result.status_code == 200
    assert result.json()["model_version"] == main.DEFAULT_MODEL


@pytest.mark.parametrize("result,code", [
    ({"candidates":[]}, "incomplete"),
    ({"candidates":[{"finishReason":"MAX_TOKENS"}]}, "incomplete"),
    ({"candidates":[{"content":{"parts":[{"text":"not json"}]}}]}, "invalid_response")
])
def test_unusable_provider_response(monkeypatch, result, code):
    async def respond(self, url, **kwargs):
        return httpx.Response(200, request=httpx.Request("POST", url), json=result)

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    assert post(payload).json() == {"detail":{"code":code}}


def test_provider_timeout(monkeypatch):
    async def respond(*args, **kwargs):
        raise httpx.ReadTimeout("private")
    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.setattr(httpx.AsyncClient, "post", respond)
    assert post(payload).json() == {"detail":{"code":"timeout"}}


def test_live_check_uses_two_synthetic_requests(monkeypatch, capsys):
    import check_gemini
    calls = []

    async def mock(ctx, authorization):
        calls.append(ctx.intent)
        assert authorization == "Bearer example"
        return {"model":"gemini", "model_version":main.DEFAULT_MODEL,
                "excerpt":ctx.sources[0].text, "tokens":30}

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    async def metadata(self, url, *, headers):
        assert url.endswith(main.DEFAULT_MODEL)
        assert headers["x-goog-api-key"] == FIXTURE_KEY
        return httpx.Response(200, json={"supportedGenerationMethods": ["generateContent"]})

    monkeypatch.setattr(httpx.AsyncClient, "get", metadata)
    monkeypatch.setattr(check_gemini, "answer", mock)
    assert asyncio.run(check_gemini.check()) == 0
    assert calls == ["arrival", "owner_report"]
    assert FIXTURE_KEY not in capsys.readouterr().out


@pytest.mark.parametrize("key", ["", "x", "a" * 19, "a" * 20 + " b", "é" * 40])
def test_invalid_key_stops_before_request(monkeypatch, capsys, key):
    import check_gemini

    async def unexpected(*args, **kwargs):
        raise AssertionError("Incomplete key must not be sent")

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", key)
    monkeypatch.setattr(httpx.AsyncClient, "post", unexpected)
    monkeypatch.setattr(httpx.AsyncClient, "get", unexpected)
    assert not main.health()["configured"]
    assert post(payload).json() == {"detail": {"code": "configuration"}}
    assert asyncio.run(check_gemini.check()) == 1
    assert "FAIL key:" in capsys.readouterr().out


@pytest.mark.parametrize("response,reason,kind", [
    (httpx.Response(400, text="<html>secret body</html>", headers={"content-type":"text/html"}), "model_request", "html"),
    (httpx.Response(400, json={"error":{"message":"API key not valid. " + FIXTURE_KEY}}), "credential", "json"),
    (httpx.Response(404, json={"error":{"message":FIXTURE_KEY}}), "model_request", "json"),
    (httpx.Response(429, json={"error":{"message":FIXTURE_KEY}}), "quota", "json"),
])
def test_model_preflight_diagnostics_are_safe(monkeypatch, capsys, response, reason, kind):
    import check_gemini

    async def get(*args, **kwargs):
        return response

    async def unexpected(*args, **kwargs):
        raise AssertionError("Generation must stop when model check fails")

    monkeypatch.setenv("CONCIERGE_PROVIDER", "gemini")
    monkeypatch.setenv("GEMINI_API_KEY", FIXTURE_KEY)
    monkeypatch.setattr(httpx.AsyncClient, "get", get)
    monkeypatch.setattr(check_gemini, "answer", unexpected)
    assert asyncio.run(check_gemini.check()) == 1
    output = capsys.readouterr().out
    assert f"MODEL CHECK: HTTP {response.status_code} ({kind})" in output
    assert f"FAIL model: {reason}" in output
    assert FIXTURE_KEY not in output
    assert "secret body" not in output
