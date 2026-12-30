import { chromium } from 'playwright-core';
import { marked } from 'marked';
import fs from 'fs';
const [src, out, title = "SRS"] = process.argv.slice(2);
const html = `<!doctype html><html><head><meta charset="utf-8"><style>
body{font-family:"Segoe UI","Nirmala UI","Mangal",Arial,sans-serif;color:#0F172A;font-size:10.5pt;line-height:1.5;margin:0}
h1{font-size:22pt;color:#1D4ED8;border-bottom:3px solid #2563EB;padding-bottom:6px}
h2{font-size:15pt;color:#1E293B;margin-top:22px;border-bottom:1px solid #DBEAFE;padding-bottom:4px;page-break-after:avoid}
h3{font-size:12pt;color:#2563EB;margin-top:16px;page-break-after:avoid}
table{border-collapse:collapse;width:100%;margin:8px 0;font-size:9.5pt}
th{background:#EFF6FF;text-align:left}th,td{border:1px solid #CBD5E1;padding:5px 7px;vertical-align:top}
tr{page-break-inside:avoid}code{background:#F4F7FE;padding:1px 4px;border-radius:3px;font-size:9pt}
hr{border:0;border-top:1px solid #DBEAFE}
</style></head><body>${marked.parse(fs.readFileSync(src,'utf8'))}</body></html>`;
const b = await chromium.launch({ executablePath: process.env.LOCALAPPDATA + '/ms-playwright/chromium-1248/chrome-win64/chrome.exe' });
const p = await b.newPage(); await p.setContent(html);
await p.pdf({ path: out, format: 'A4', margin: { top: '16mm', bottom: '16mm', left: '14mm', right: '14mm' },
  displayHeaderFooter: true, headerTemplate: '<span></span>',
  footerTemplate: `<div style="font-size:8px;width:100%;text-align:center;color:#475569">AmbitionHost Platform ${title} · page <span class="pageNumber"></span> of <span class="totalPages"></span></div>` });
await b.close();
