"""Capture self-contained HTML snapshots + screenshots of every FormLoop page."""
import sys, pathlib
from playwright.sync_api import sync_playwright

BASE = "http://localhost/formloop/auth-system/"
OUT = pathlib.Path(sys.argv[1])
USER, PW = sys.argv[2], sys.argv[3]

PUBLIC = ["login.php", "register.php", "forgot_password.php"]
DASH = ["overview", "workout", "routines", "progress", "calibration",
        "device", "participants", "settings"]
VIEWPORTS = {"desktop": (1440, 900), "mobile": (390, 844)}

# Runs in the page: inline same-origin stylesheets, freeze form values,
# drop scripts so the snapshot is static and self-contained.
INLINE_JS = r"""
async () => {
  for (const link of [...document.querySelectorAll('link[rel="stylesheet"]')]) {
    const url = new URL(link.href, location.href);
    let css = await (await fetch(url)).text();
    if (url.origin !== location.origin) {
      // Web fonts (Google Fonts): embed every font file as a data: URI,
      // since Figma's converter never fetches external URLs.
      const urls = [...new Set([...css.matchAll(/url\((https:[^)]+)\)/g)].map(m => m[1]))];
      for (const u of urls) {
        const blob = await (await fetch(u)).blob();
        const data = await new Promise(r => { const fr = new FileReader(); fr.onload = () => r(fr.result); fr.readAsDataURL(blob); });
        css = css.split(u).join(data);
      }
    }
    const style = document.createElement('style');
    style.dataset.from = url.pathname;
    style.textContent = css;
    link.replaceWith(style);
  }
  for (const el of document.querySelectorAll('input, textarea')) {
    if (el.type === 'checkbox' || el.type === 'radio') { if (el.checked) el.setAttribute('checked', ''); }
    else if (el.type !== 'password' && el.type !== 'hidden') el.setAttribute('value', el.value);
  }
  for (const el of document.querySelectorAll('select option')) {
    if (el.selected) el.setAttribute('selected', '');
  }
  for (const img of document.querySelectorAll('img[src]')) {
    const url = new URL(img.getAttribute('src'), location.href);
    if (url.origin !== location.origin) continue;
    try {
      const blob = await (await fetch(url, { credentials: 'same-origin' })).blob();
      img.setAttribute('src', await new Promise(r => { const fr = new FileReader(); fr.onload = () => r(fr.result); fr.readAsDataURL(blob); }));
      img.removeAttribute('srcset');
    } catch (e) {}
  }
  // Figma's converter ignores [hidden]/popover and re-evaluates media queries at
  // its own width, so: drop everything not rendered, and bake in the media
  // queries that match this viewport.
  for (const el of [...document.body.querySelectorAll('*')]) {
    if (!el.isConnected) continue;
    const closedPopover = el.hasAttribute('popover') && !el.matches(':popover-open');
    if (closedPopover || getComputedStyle(el).display === 'none') el.remove();
  }
  document.querySelectorAll('noscript').forEach(n => n.remove());
  // Converter collapses some heights (aspect-ratio, grid 1fr rows, stretch):
  // pin every non-inline box to its rendered size. Measure all first, then write.
  const boxes = [document.body, ...document.body.querySelectorAll('*')]
    .filter(el => !['inline', 'contents'].includes(getComputedStyle(el).display) && !(el instanceof SVGElement && !(el instanceof SVGSVGElement)))
    .map(el => [el, el.getBoundingClientRect()]);
  // The site sizes type, spacing and borders with vw/vh. Figma's converter (and
  // the combined multi-page files) render at a different viewport, so freeze
  // every such value to the px it computed to here. Read everything, then write.
  const FREEZE = ['font-size', 'line-height', 'letter-spacing',
    'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
    'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
    'row-gap', 'column-gap', 'border-top-width', 'border-right-width',
    'border-bottom-width', 'border-left-width', 'max-width', 'max-height',
    'min-width', 'min-height'];
  const frozen = [document.body, ...document.body.querySelectorAll('*')].map(el => {
    const cs = getComputedStyle(el);
    return [el, FREEZE.map(p => [p, cs.getPropertyValue(p)])];
  });
  for (const [el, props] of frozen)
    for (const [p, v] of props) if (v && v !== 'normal' && v !== 'none' && v !== 'auto') el.style.setProperty(p, v, 'important');
  const hasText = el => [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim());
  // Any element whose text renders on one line: keep it on one line in Figma.
  const singleLine = [...document.body.querySelectorAll('*')].filter(el => {
    if (!hasText(el)) return false;
    const range = document.createRange(); range.selectNodeContents(el);
    const tops = new Set([...range.getClientRects()].filter(r => r.width > 0).map(r => Math.round(r.top)));
    return tops.size <= 1;
  });
  for (const el of singleLine) {
    el.style.setProperty('white-space', 'nowrap', 'important');
    el.style.setProperty('text-overflow', 'clip', 'important');
    el.style.setProperty('overflow', 'visible', 'important');
  }
  for (const [el, r] of boxes) {
    if (hasText(el)) continue;  // text boxes size to their text; pinning makes Figma wrap early
    el.style.setProperty('width', r.width + 'px', 'important');
    el.style.setProperty('height', r.height + 'px', 'important');
    el.style.setProperty('box-sizing', 'border-box', 'important');
  }
  const flatten =(rules) => [...rules].map(r => {
    if (r instanceof CSSMediaRule) return window.matchMedia(r.conditionText).matches ? flatten(r.cssRules) : '';
    return r.cssText;
  }).join('\n');
  for (const style of document.querySelectorAll('style')) {
    if (style.sheet) style.textContent = flatten(style.sheet.cssRules);
  }
  const pin = document.createElement('style');
  pin.textContent = `html{width:${innerWidth}px;min-width:${innerWidth}px}body{min-height:${innerHeight}px}`;
  document.head.append(pin);
  document.querySelectorAll('script, input[name="csrf_token"]').forEach(s => s.remove());
  for (const a of document.querySelectorAll('[href],[src]')) {
    for (const attr of ['href', 'src']) {
      const v = a.getAttribute(attr);
      if (v && !v.startsWith('#') && !v.startsWith('data:')) a.setAttribute(attr, new URL(v, location.href).href);
    }
  }
}
"""

def snap(page, name, vp):
    try:
        page.wait_for_load_state("networkidle", timeout=5000)
    except Exception:
        pass  # pages that poll the API never go idle
    page.wait_for_timeout(1000)  # let JS-driven charts/animations settle
    (OUT / "png").mkdir(parents=True, exist_ok=True)
    (OUT / "html").mkdir(parents=True, exist_ok=True)
    page.screenshot(path=OUT / "png" / f"{name}-{vp}.png", full_page=True)
    page.evaluate(INLINE_JS)
    (OUT / "html" / f"{name}-{vp}.html").write_text("<!doctype html>\n" + page.content())
    print("captured", name, vp, page.url)

with sync_playwright() as p:
    browser = p.chromium.launch()
    for vp, (w, h) in VIEWPORTS.items():
        ctx = browser.new_context(viewport={"width": w, "height": h}, device_scale_factor=2)
        page = ctx.new_page()
        for f in PUBLIC:
            page.goto(BASE + f)
            snap(page, f.removesuffix(".php"), vp)
        page.goto(BASE + "login.php")
        page.fill("#username", USER)
        page.fill("#password", PW)
        page.locator("form.auth-form [type=submit]").click()
        page.wait_for_load_state("networkidle")
        if "login.php" in page.url:
            sys.exit(f"login failed, still at {page.url}")
        for key in DASH:
            page.goto(f"{BASE}dashboard.php?page={key}")
            snap(page, f"dashboard-{key}", vp)
        ctx.close()
    browser.close()
