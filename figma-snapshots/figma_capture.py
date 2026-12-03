"""usage: figma_capture.py URL CAPTURE_ID PROMPT_ID [WIDTH]  - inject Figma capture.js and submit."""
import sys, json
from playwright.sync_api import sync_playwright
url, cid, pid = sys.argv[1:4]; width = int(sys.argv[4]) if len(sys.argv) > 4 else 1440
endpoint = f"https://mcp.figma.com/mcp/capture/{cid}/submit?bindVariables=true&promptId={pid}"
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": width, "height": 900})
    pg.goto(url); pg.wait_for_timeout(1000)
    js = pg.context.request.get("https://mcp.figma.com/mcp/html-to-design/capture.js").text()
    pg.evaluate("(s) => { const el = document.createElement('script'); el.textContent = s; document.head.appendChild(el); }", js)
    pg.wait_for_timeout(500)
    r = pg.evaluate("([c, e]) => window.figma.captureForDesign({ captureId: c, endpoint: e, selector: 'body' })", [cid, endpoint])
    print(json.dumps(r)[:500]); b.close()
