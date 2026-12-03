"""Combine several snapshots that share a stylesheet into one HTML document,
one `.fl-frame` element per page, so a single html_to_figma upload (with
cssSelector=".fl-frame") creates one frame per page.

usage: combine.py OUT.html snap1.html snap2.html ...
"""
import re, sys, pathlib

out, files = pathlib.Path(sys.argv[1]), [pathlib.Path(f) for f in sys.argv[2:]]

def split(doc):
    head = re.search(r"<head[^>]*>(.*?)</head>", doc, re.S).group(1)
    m = re.search(r"<body([^>]*)>(.*)</body>", doc, re.S)
    return head, m.group(1), m.group(2)

def retarget_body(css):
    # Rewrite `body` selectors to `.fl-frame`, leaving url(...) data untouched.
    parts = re.split(r"(url\([^)]*\))", css)
    return "".join(p if p.startswith("url(") else
                   re.sub(r"(?<![\w.#-])body(?![\w-])", ".fl-frame", p) for p in parts)

head, _, _ = split(files[0].read_text())
# Drop the per-page html width pin; each .fl-frame carries its own size.
head = re.sub(r"<style>html\{width:[^<]*</style>", "", head)
head = re.sub(r"(<style[^>]*>)(.*?)(</style>)",
              lambda m: m.group(1) + retarget_body(m.group(2)) + m.group(3), head, flags=re.S)

screens = []
for f in files:
    _, attrs, body = split(f.read_text())
    cls = re.search(r'class="([^"]*)"', attrs)
    style = re.search(r'style="([^"]*)"', attrs)
    data = " ".join(re.findall(r'data-[\w-]+="[^"]*"', attrs))
    screens.append(
        f'<div class="fl-frame {cls.group(1) if cls else ""}" {data} data-name="{f.stem}" '
        f'style="{style.group(1) if style else ""}">{body}</div>')

layout = ("<style>html,body{margin:0;padding:0}"
          "body{display:flex;gap:120px;align-items:flex-start;width:max-content}"
          ".fl-frame{position:relative;transform:translateZ(0);overflow:hidden;flex:none}</style>")
out.write_text(f"<!doctype html>\n<html><head>{head}{layout}</head><body>{''.join(screens)}</body></html>")
print(out, len(files), "screens", round(out.stat().st_size / 1e6, 1), "MB")
