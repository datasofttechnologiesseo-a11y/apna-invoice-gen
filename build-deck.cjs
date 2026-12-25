// Builds the "Getting started" PowerPoint for Apna Invoice.
//
// Screens come from the fictional demo business "Sharma Electricals, Pune"
// (public/brand/screens). Never use real customer data here.
//
// Needs pptxgenjs, sharp, react, react-dom and react-icons. They are not
// app dependencies, so install them in any folder and point NODE_PATH at it:
//   NODE_PATH=/path/to/node_modules node build-deck.cjs
// Writes public/downloads/apna-invoice-getting-started.pptx

const path = require("path");
const pptxgen = require("pptxgenjs");
const sharp = require("sharp");
const React = require("react");
const { renderToStaticMarkup } = require("react-dom/server");
const Lu = require("react-icons/lu");

const ROOT = __dirname;
const SCREENS = path.join(ROOT, "public/brand/screens");
const LOGO = path.join(ROOT, "public/brand/apna-invoice-logo-512.png");
const OUT = path.join(ROOT, "public/downloads/apna-invoice-getting-started.pptx");

// Brand colours, taken from the logo and the app.
const NAVY = "0B2F63";      // "Apna" in the logo
const DEEP = "0F2844";      // app sidebar
const TEAL = "0F8892";      // "Invoice" in the logo
const TEAL_D = "13636C";
const TEAL_50 = "EEFBFC";
const TEAL_100 = "D4F4F7";
const AMBER = "B45309";     // amber text on white
const AMBER_B = "F2A33A";   // amber on dark
const AMBER_50 = "FFF8EB";
const INK = "111827";
const BODY = "374151";
const MUTED = "6B7280";
const RING = "E3E8EE";
const SOFT = "F6F9FB";
const WHITE = "FFFFFF";
const FONT = "Calibri";

const W = 10, H = 5.625;

// ── Images ───────────────────────────────────────────────────────────
const b64 = (buf, mime) => `${mime};base64,` + buf.toString("base64");

// The whole app window, sidebar and logo included. `box` crops to one part.
async function desktop(name, box) {
  const file = path.join(SCREENS, `${name}-2x.webp`);
  const m = await sharp(file).metadata();
  box = box || { left: 0, top: 0, width: m.width, height: Math.min(m.height, 1600) };
  const buf = await sharp(file).extract(box).resize(1600).jpeg({ quality: 84, mozjpeg: true }).toBuffer();
  return { data: b64(buf, "image/jpeg"), ratio: box.height / box.width };
}

async function phoneShot(name) {
  const buf = await sharp(path.join(SCREENS, `${name}-2x.webp`)).resize(560).jpeg({ quality: 84, mozjpeg: true }).toBuffer();
  return { data: b64(buf, "image/jpeg"), ratio: 1298 / 600 };
}

async function crop(name, box, width) {
  const buf = await sharp(path.join(SCREENS, `${name}-2x.webp`)).extract(box).resize(width).jpeg({ quality: 86, mozjpeg: true }).toBuffer();
  return { data: b64(buf, "image/jpeg"), ratio: box.height / box.width };
}

async function icon(Comp, color, px = 192) {
  const svg = renderToStaticMarkup(React.createElement(Comp, { color: "#" + color, size: px, strokeWidth: 2 }));
  const buf = await sharp(Buffer.from(svg)).png().toBuffer();
  return b64(buf, "image/png");
}

// ── Drawing helpers ──────────────────────────────────────────────────
function shadow() {
  return { type: "outer", color: "0B2F63", opacity: 0.1, blur: 10, offset: 2, angle: 90 };
}

function text(s, t, o) {
  s.addText(t, Object.assign({ fontFace: FONT, color: BODY, margin: 0, isTextBox: true, valign: "top" }, o));
}

function card(s, x, y, w, h, fill = WHITE, withShadow = true) {
  s.addShape("roundRect", {
    x, y, w, h, rectRadius: 0.1,
    fill: { color: fill }, line: { color: fill === WHITE ? RING : fill, width: 0.75 },
    shadow: withShadow ? shadow() : undefined,
  });
}

function chip(s, label, x, y, w, fill, color, size = 10.5) {
  s.addShape("roundRect", { x, y, w, h: 0.3, rectRadius: 0.15, fill: { color: fill }, line: { color: fill } });
  text(s, label, { x, y, w, h: 0.3, fontSize: size, bold: true, color, align: "center", valign: "middle" });
}

function iconDot(s, img, x, y, d, bg = TEAL_50) {
  s.addShape("ellipse", { x, y, w: d, h: d, fill: { color: bg }, line: { color: bg } });
  const p = d * 0.24;
  s.addImage({ data: img, x: x + p, y: y + p, w: d - 2 * p, h: d - 2 * p });
}

function numDot(s, n, x, y, d = 0.34, bg = TEAL, fg = WHITE, size = 13) {
  s.addShape("ellipse", { x, y, w: d, h: d, fill: { color: bg }, line: { color: bg } });
  text(s, String(n), { x, y, w: d, h: d, fontSize: size, bold: true, color: fg, align: "center", valign: "middle" });
}

// A browser-style frame around a desktop screen. Returns the frame height.
function screen(s, shot, x, y, w) {
  const pad = 0.05, top = 0.24;
  const iw = w - 2 * pad, ih = iw * shot.ratio, fh = ih + top + pad;
  s.addShape("roundRect", { x, y, w, h: fh, rectRadius: 0.08, fill: { color: WHITE }, line: { color: RING, width: 0.75 }, shadow: shadow() });
  ["F87171", "FBBF24", "34D399"].forEach((c, i) => {
    s.addShape("ellipse", { x: x + 0.12 + i * 0.13, y: y + 0.085, w: 0.075, h: 0.075, fill: { color: c }, line: { color: c } });
  });
  s.addImage({ data: shot.data, x: x + pad, y: y + top, w: iw, h: ih });
  return fh;
}

// A phone around a mobile screen. Returns the frame height.
function phone(s, shot, x, y, w) {
  const pad = 0.055, iw = w - 2 * pad, ih = iw * shot.ratio, fh = ih + 2 * pad;
  s.addShape("roundRect", { x, y, w, h: fh, rectRadius: 0.16, fill: { color: "0B1220" }, line: { color: "0B1220" }, shadow: shadow() });
  s.addImage({ data: shot.data, x: x + pad, y: y + pad, w: iw, h: ih });
  return fh;
}

function header(s, eyebrow, title, isNew = false) {
  text(s, eyebrow, { x: 0.5, y: 0.36, w: 7.5, h: 0.26, fontSize: 11, bold: true, color: AMBER, charSpacing: 1 });
  text(s, title, { x: 0.5, y: 0.62, w: 8.2, h: 0.6, fontSize: 26, bold: true, color: NAVY });
  if (isNew) chip(s, "New", 8.85, 0.36, 0.65, AMBER_50, AMBER, 10.5);
}

// Paragraph list; an item is "text" or ["Bold lead", " rest of the line"].
function list(s, items, o) {
  const runs = [];
  items.forEach((it, i) => {
    const last = i === items.length - 1;
    const para = { bullet: { indent: 14 }, paraSpaceAfter: o.gap ?? 7 };
    if (Array.isArray(it)) {
      runs.push({ text: it[0], options: Object.assign({ bold: true, color: INK }, para) });
      runs.push({ text: it[1], options: { breakLine: !last } });
    } else {
      runs.push({ text: it, options: Object.assign({ breakLine: !last }, para) });
    }
  });
  text(s, runs, Object.assign({ fontSize: 13, color: BODY }, o));
}

// Icon, bold title and a line of text, stacked as rows.
function rows(s, items, x, y, w, rowH, d = 0.46) {
  items.forEach((r, i) => {
    const yy = y + i * rowH;
    iconDot(s, r.icon, x, yy + 0.02, d);
    text(s, r.title, { x: x + d + 0.18, y: yy, w: w - d - 0.18, h: 0.28, fontSize: 13.5, bold: true, color: NAVY });
    text(s, r.text, { x: x + d + 0.18, y: yy + 0.29, w: w - d - 0.18, h: rowH - 0.32, fontSize: 12, color: BODY });
  });
}

// Grid of small cards: icon, title, text.
function tiles(s, items, cols, x0, y0, w, h, gap = 0.2) {
  items.forEach((t, i) => {
    const x = x0 + (i % cols) * (w + gap), y = y0 + Math.floor(i / cols) * (h + gap);
    card(s, x, y, w, h);
    iconDot(s, t.icon, x + 0.18, y + 0.18, 0.44);
    text(s, t.title, { x: x + 0.72, y: y + 0.18, w: w - 0.85, h: 0.44, fontSize: 13, bold: true, color: NAVY, valign: "middle" });
    text(s, t.text, { x: x + 0.18, y: y + 0.72, w: w - 0.34, h: h - 0.82, fontSize: 11, color: BODY });
    if (t.badge) chip(s, t.badge, x + w - 0.95, y - 0.12, 0.8, AMBER_50, AMBER, 9.5);
  });
}

// ── Build ────────────────────────────────────────────────────────────
(async () => {
  const I = {};
  const ic = {
    receipt: Lu.LuReceipt, file: Lu.LuFileText, wallet: Lu.LuWallet, bell: Lu.LuBell, cart: Lu.LuShoppingCart,
    pkg: Lu.LuPackage, bank: Lu.LuLandmark, fileCheck: Lu.LuFileCheck, chart: Lu.LuChartColumn, mic: Lu.LuMic,
    users: Lu.LuUsers, building: Lu.LuBuilding2, whatsapp: Lu.LuMessageCircle, mail: Lu.LuMail, link: Lu.LuLink,
    sms: Lu.LuMessageSquare, phone: Lu.LuSmartphone, db: Lu.LuDatabase, repeat: Lu.LuRepeat, truck: Lu.LuTruck,
    minus: Lu.LuFileMinus, plus: Lu.LuFilePlus, clip: Lu.LuClipboardList, coins: Lu.LuHandCoins, cash: Lu.LuBanknote,
    check: Lu.LuCircleCheck, printer: Lu.LuPrinter, book: Lu.LuBookOpen, call: Lu.LuPhone, gift: Lu.LuGift,
    lock: Lu.LuLock, download: Lu.LuDownload, store: Lu.LuStore, rupee: Lu.LuIndianRupee, boxes: Lu.LuBoxes,
    scale: Lu.LuScale, sheet: Lu.LuFileSpreadsheet, userCog: Lu.LuUserCog, compare: Lu.LuGitCompare,
    shield: Lu.LuShieldCheck, upload: Lu.LuUpload, json: Lu.LuFileCode, calendar: Lu.LuCalendarClock,
    clipCheck: Lu.LuClipboardCheck, userPlus: Lu.LuUserPlus, dash: Lu.LuLayoutDashboard, key: Lu.LuKeyRound,
  };
  for (const [k, C] of Object.entries(ic)) I[k] = await icon(C, TEAL);
  const IW = {};
  for (const k of ["mic", "bell", "building", "sheet", "sparkle"].filter((k) => ic[k])) IW[k] = await icon(ic[k], WHITE);

  const S = {
    dashboard: await desktop("dashboard"),
    invoiceForm: await desktop("invoice-form", { left: 400, top: 445, width: 2160, height: 1155 }),
    invoiceView: await desktop("invoice-view"),
    bank: await desktop("bank"),
    purchases: await desktop("purchases"),
    stock: await desktop("stock"),
    reports: await desktop("reports"),
    receipts: await crop("invoice-view", { left: 1850, top: 945, width: 650, height: 270 }, 900),
    mParties: await phoneShot("m-parties"),
    mDash: await phoneShot("m-dashboard"),
    mForm: await phoneShot("m-invoice-form"),
  };
  const logoBuf = await sharp(LOGO).extract({ left: 14, top: 70, width: 483, height: 370 }).png().toBuffer();
  const markBuf = await sharp(LOGO).extract({ left: 155, top: 68, width: 201, height: 235 })
    .extend({ left: 17, right: 17, top: 0, bottom: 0, background: "#ffffff" }).resize(160).png().toBuffer();
  const logo = b64(logoBuf, "image/png"), mark = b64(markBuf, "image/png");

  const pres = new pptxgen();
  pres.layout = "LAYOUT_16x9";
  pres.author = "Datasoft Technologies";
  pres.company = "Datasoft Technologies";
  pres.title = "Getting started with Apna Invoice";
  pres.subject = "GST billing software for Indian businesses";
  pres.theme = { headFontFace: FONT, bodyFontFace: FONT };

  pres.defineSlideMaster({
    title: "CONTENT",
    background: { color: WHITE },
    objects: [
      { image: { data: mark, x: 0.5, y: 5.17, w: 0.24, h: 0.24 } },
      { text: { text: "Apna Invoice  ·  GST billing software for Indian businesses", options: { x: 0.82, y: 5.17, w: 6, h: 0.24, fontFace: FONT, fontSize: 9, color: MUTED, margin: 0, valign: "middle" } } },
    ],
    slideNumber: { x: 9.0, y: 5.17, w: 0.5, h: 0.24, fontFace: FONT, fontSize: 9, color: MUTED, align: "right" },
  });
  pres.defineSlideMaster({ title: "DARK", background: { color: DEEP }, objects: [] });

  const add = (section, master = "CONTENT") => pres.addSlide({ masterName: master, sectionTitle: section });

  // 1. Cover ──────────────────────────────────────────────────────────
  pres.addSection({ title: "Welcome" });
  {
    const s = add("Welcome", "DARK");
    s.addShape("roundRect", { x: 0.6, y: 0.55, w: 2.1, h: 1.66, rectRadius: 0.12, fill: { color: WHITE }, line: { color: WHITE } });
    s.addImage({ data: logo, x: 0.72, y: 0.62, w: 1.86, h: 1.86 * 370 / 483 });
    text(s, "Getting started guide", { x: 0.6, y: 2.55, w: 5, h: 0.3, fontSize: 13, bold: true, color: AMBER_B });
    text(s, "GST billing software for Indian businesses", { x: 0.6, y: 2.86, w: 4.9, h: 1.15, fontSize: 32, bold: true, color: WHITE });
    text(s, "Make GST bills, collect payments, keep stock and get your GST returns ready, from one account on your computer and phone.", { x: 0.6, y: 4.05, w: 4.7, h: 0.7, fontSize: 13, color: "C9D6E8" });
    text(s, "apnainvoice.com  ·  Datasoft Technologies", { x: 0.6, y: 4.98, w: 5, h: 0.3, fontSize: 11, color: "9FB3CC" });
    screen(s, S.dashboard, 5.55, 0.75, 4.0);
    phone(s, S.mDash, 8.4, 2.1, 1.15);
    s.addNotes("Apna Invoice is GST billing software for Indian businesses. This guide walks through set-up and the day-to-day work: bills, payments, purchases, stock, GST returns and reports.");
  }

  // 2. What it does ───────────────────────────────────────────────────
  {
    const s = add("Welcome");
    header(s, "What Apna Invoice does", "Your billing, payments and GST in one place");
    tiles(s, [
      { icon: I.receipt, title: "Sales bills", text: "GST invoices, quotations, proforma invoices, delivery challans, credit and debit notes." },
      { icon: I.wallet, title: "Payments", text: "Receipts, part payments, TDS, advances and a UPI QR on every bill." },
      { icon: I.bell, title: "Reminders", text: "Overdue reminders by email on their own, and on WhatsApp in one tap." },
      { icon: I.cart, title: "Purchases", text: "Purchase bills, expenses and cash memos, with your input tax credit." },
      { icon: I.pkg, title: "Stock", text: "Stock moves with your bills. Low stock shows up on the dashboard." },
      { icon: I.bank, title: "Banking", text: "Upload your bank statement and settle bills straight from it." },
      { icon: I.fileCheck, title: "GST returns", text: "GSTR-1 JSON, 2B match, GSTR-3B, IFF, CMP-08, GSTR-9, e-invoice and e-way bill files." },
      { icon: I.chart, title: "Reports", text: "Profit and loss, party ledgers, aging, registers and Tally export for your CA." },
    ], 4, 0.5, 1.42, 2.1, 1.65);
  }

  // 3. Guide map ──────────────────────────────────────────────────────
  {
    const s = add("Welcome");
    header(s, "In this guide", "Six parts, in the order you will use them");
    const parts = [
      ["Set up", "Account, business, parties and items"],
      ["Make bills", "Invoices, voice entry, printing and sharing"],
      ["Get paid", "Receipts, reminders and bank matching"],
      ["Buy and stock", "Purchase bills, expenses and stock"],
      ["GST returns", "Filing centre, e-invoice and e-way bill"],
      ["Run the business", "Reports, team, backups and help"],
    ];
    s.addShape("line", { x: 1.25, y: 1.98, w: 7.5, h: 0, line: { color: TEAL_100, width: 2.5 } });
    parts.forEach(([t, d], i) => {
      const cx = 1.25 + i * 1.5;
      numDot(s, i + 1, cx - 0.31, 1.67, 0.62, TEAL, WHITE, 18);
      text(s, t, { x: cx - 0.72, y: 2.45, w: 1.44, h: 0.3, fontSize: 14, bold: true, color: NAVY, align: "center" });
      text(s, d, { x: cx - 0.72, y: 2.78, w: 1.44, h: 0.75, fontSize: 11, color: BODY, align: "center" });
    });
    card(s, 0.5, 3.85, 9, 0.95, TEAL_50, false);
    iconDot(s, I.receipt, 0.75, 4.08, 0.5, WHITE);
    text(s, [
      { text: "New to GST billing? ", options: { bold: true, color: NAVY } },
      { text: "Parts 1 and 2 are all you need to send your first bill. Come back to the rest as your business needs it." },
    ], { x: 1.45, y: 3.98, w: 7.8, h: 0.7, fontSize: 13, valign: "middle" });
  }

  // 4. Sign up and business ───────────────────────────────────────────
  pres.addSection({ title: "Set up" });
  {
    const s = add("Set up");
    header(s, "Part 1  ·  Set up", "Sign up and add your business");
    const cols = [
      ["Create your account", [
        "Click Start now on apnainvoice.com",
        "Enter your name, mobile number, email and a password, or use Sign up with Google",
        "Type the 6-digit code we email you",
        "No card required to sign up",
      ]],
      ["Add your business", [
        "Business name and state are all you need to start",
        "Type your GSTIN and the state fills in from it",
        "Add address, PAN, logo, bank and UPI details whenever you like",
        "Bill numbers run like INV/2026-27/0001 and restart every 1 April",
      ]],
    ];
    cols.forEach(([t, items], i) => {
      const x = 0.5 + i * 4.65;
      card(s, x, 1.42, 4.35, 3.1);
      numDot(s, i + 1, x + 0.25, 1.65, 0.44, TEAL, WHITE, 15);
      text(s, t, { x: x + 0.85, y: 1.65, w: 3.3, h: 0.44, fontSize: 16, bold: true, color: NAVY, valign: "middle" });
      list(s, items, { x: x + 0.28, y: 2.3, w: 3.85, h: 2.5, fontSize: 13, gap: 8 });
    });
  }

  // 5. Parties and items ──────────────────────────────────────────────
  {
    const s = add("Set up");
    header(s, "Part 1  ·  Set up", "Add your parties and items");
    rows(s, [
      { icon: I.users, title: "Customers", text: "Name and state are enough. Add a GSTIN only for B2B parties." },
      { icon: I.store, title: "Suppliers", text: "Save the vendors you buy from, with their GSTIN, for purchase bills." },
      { icon: I.boxes, title: "Items", text: "Save HSN or SAC, unit, rate and GST % once. Type a few letters on a bill." },
      { icon: I.sheet, title: "Import from Excel", text: "Bring in customers, suppliers and items from our Excel template." },
      { icon: I.book, title: "Party ledger", text: "A running balance for every party, ready to send as a PDF statement." },
    ], 0.5, 1.42, 6.6, 0.71, 0.44);
    phone(s, S.mParties, 7.55, 1.3, 1.72);
  }

  // 6. Dashboard ──────────────────────────────────────────────────────
  {
    const s = add("Set up");
    header(s, "Part 1  ·  Set up", "Your dashboard, every morning");
    screen(s, S.dashboard, 0.5, 1.35, 5.2);
    const cards = [
      ["Sales and money received", "This month, with the change from last month."],
      ["Who owes you", "Outstanding receivables, with a Remind button for each party."],
      ["What you owe", "Payables to your suppliers, so nothing is paid late."],
      ["Needs attention", "Overdue bills, GST returns due, bank lines to check and low stock."],
    ];
    cards.forEach(([t, d], i) => {
      const y = 1.35 + i * 0.93;
      card(s, 5.95, y, 3.55, 0.8);
      text(s, t, { x: 6.15, y: y + 0.1, w: 3.2, h: 0.26, fontSize: 12.5, bold: true, color: NAVY });
      text(s, d, { x: 6.15, y: y + 0.37, w: 3.2, h: 0.4, fontSize: 11, color: BODY });
    });
  }

  // 7. Make an invoice ────────────────────────────────────────────────
  pres.addSection({ title: "Make bills" });
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "Make a GST invoice");
    const steps = [
      "Click New invoice and pick the party, or add a new one without leaving the bill",
      "Add items: description, HSN or SAC, quantity, rate and GST %",
      "Add a discount, a ship-to address or transport details if you need them",
      "Check the totals. The tax updates as you type",
      "Save as draft, or Save and issue",
    ];
    steps.forEach((t, i) => {
      const y = 1.45 + i * 0.68;
      numDot(s, i + 1, 0.5, y, 0.36);
      text(s, t, { x: 1.02, y: y - 0.03, w: 3.55, h: 0.62, fontSize: 12.5, color: BODY });
    });
    screen(s, S.invoiceForm, 4.85, 1.4, 4.65);
  }

  // 8. Tax split ──────────────────────────────────────────────────────
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "The right GST, worked out for you");
    const cmp = [
      ["Same state", "Maharashtra to Maharashtra", "₹900 + ₹900", "CGST + SGST on ₹10,000 at 18%"],
      ["Another state", "Maharashtra to Karnataka", "₹1,800", "IGST on ₹10,000 at 18%"],
    ];
    cmp.forEach(([k, route, big, cap], i) => {
      const x = 0.5 + i * 4.65;
      card(s, x, 1.42, 4.35, 2.3);
      chip(s, k, x + 0.3, 1.65, 1.35, TEAL_50, TEAL_D, 11);
      text(s, route, { x: x + 0.3, y: 2.07, w: 3.8, h: 0.3, fontSize: 13, color: BODY });
      text(s, big, { x: x + 0.3, y: 2.42, w: 3.8, h: 0.7, fontSize: 36, bold: true, color: NAVY });
      text(s, cap, { x: x + 0.3, y: 3.17, w: 3.8, h: 0.3, fontSize: 12, color: MUTED });
    });
    const notes = [
      [I.truck, "Place of supply follows the ship-to address when goods go somewhere else."],
      [I.scale, "Reverse charge bills print the declaration the law asks for."],
      [I.store, "Composition dealers get a bill of supply, with no tax charged."],
    ];
    notes.forEach(([img, t], i) => {
      const x = 0.5 + i * 3.07;
      card(s, x, 3.95, 2.87, 0.95, SOFT, false);
      iconDot(s, img, x + 0.15, 4.18, 0.46, WHITE);
      text(s, t, { x: x + 0.73, y: 4.03, w: 2.02, h: 0.8, fontSize: 11, color: BODY, valign: "middle" });
    });
  }

  // 9. Voice entry ────────────────────────────────────────────────────
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "Speak the bill, and the form fills itself", true);
    const said = [
      ["Say it in English", "“Sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%”", TEAL_50, TEAL_D],
      ["Or in Hindi, typed in English letters", "“Sharma Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya hai, bill bana do”", AMBER_50, AMBER],
    ];
    said.forEach(([label, quote, bg, fg], i) => {
      const y = 1.45 + i * 1.42;
      card(s, 0.5, y, 5.1, 1.25, bg, false);
      s.addShape("ellipse", { x: 0.72, y: y + 0.32, w: 0.6, h: 0.6, fill: { color: i === 0 ? TEAL : AMBER }, line: { color: i === 0 ? TEAL : AMBER } });
      s.addImage({ data: IW.mic, x: 0.86, y: y + 0.46, w: 0.32, h: 0.32 });
      text(s, label, { x: 1.55, y: y + 0.14, w: 3.9, h: 0.26, fontSize: 11, bold: true, color: fg });
      text(s, quote, { x: 1.55, y: y + 0.42, w: 3.9, h: 0.75, fontSize: 14, italic: true, color: NAVY });
    });
    text(s, "Works on invoices, quotations, purchase bills and cash memos, on your computer and phone, in Chrome, Edge or Safari.", { x: 0.5, y: 4.35, w: 5.1, h: 0.55, fontSize: 11.5, color: MUTED });
    const steps = [
      "Click Speak the bill",
      "Say who bought, what, how many and the price",
      "The bill opens with the party, items and GST filled in",
      "Check it and press Save. Nothing is saved before that",
    ];
    steps.forEach((t, i) => {
      const y = 1.5 + i * 0.82;
      numDot(s, i + 1, 5.95, y, 0.38);
      text(s, t, { x: 6.48, y: y - 0.02, w: 3.0, h: 0.72, fontSize: 13, color: BODY });
    });
  }

  // 10. Issue and print ───────────────────────────────────────────────
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "Issue, print and pick a bill style");
    screen(s, S.invoiceView, 0.5, 1.4, 5.0);
    text(s, "Five bill styles, same GST format", { x: 5.8, y: 1.42, w: 3.7, h: 0.3, fontSize: 13, bold: true, color: NAVY });
    const styles = [["Classic", "1E3A8A"], ["Executive", "7F1D1D"], ["Minimal", "334155"], ["Mercantile", "166534"], ["Heritage", "881337"]];
    styles.forEach(([n, c], i) => chip(s, n, 5.8 + (i % 3) * 1.24, 1.82 + Math.floor(i / 3) * 0.4, 1.14, c, WHITE, 10.5));
    list(s, [
      ["Issue", " gives the bill its number and locks the amounts"],
      ["A4 PDF", " with original, duplicate and triplicate copies"],
      ["Thermal print", " for the shop counter"],
      ["UPI QR", " on every bill once you add your UPI ID"],
      ["Amount in words", " in lakh and crore"],
    ], { x: 5.8, y: 2.78, w: 3.7, h: 2.2, fontSize: 12.5, gap: 6 });
  }

  // 11. Share ─────────────────────────────────────────────────────────
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "Share the bill and follow up");
    tiles(s, [
      { icon: I.whatsapp, title: "WhatsApp", text: "A ready message with the bill number, amount and link." },
      { icon: I.mail, title: "Email", text: "The PDF goes as an attachment, sent from inside the app." },
      { icon: I.link, title: "Link", text: "Your customer opens the bill without logging in, for 30 days." },
      { icon: I.sms, title: "SMS", text: "Bills and reminders by SMS. Part of the Premium plan, coming soon.", badge: "Premium" },
    ], 4, 0.5, 1.5, 2.1, 1.7);
    card(s, 0.5, 3.5, 9, 1.38, TEAL_50, false);
    s.addShape("ellipse", { x: 0.78, y: 3.88, w: 0.6, h: 0.6, fill: { color: TEAL }, line: { color: TEAL } });
    s.addImage({ data: IW.bell, x: 0.92, y: 4.02, w: 0.32, h: 0.32 });
    text(s, "Payment reminders", { x: 1.62, y: 3.66, w: 7.6, h: 0.3, fontSize: 14, bold: true, color: NAVY });
    text(s, "Email reminders go out on their own once a bill is past its due date. From Who owes you on the dashboard, or from Receivables aging, send each party a WhatsApp reminder in one tap.", { x: 1.62, y: 3.98, w: 7.6, h: 0.8, fontSize: 12.5, color: BODY });
  }

  // 12. Other documents ───────────────────────────────────────────────
  {
    const s = add("Make bills");
    header(s, "Part 2  ·  Make bills", "Every other document you need");
    tiles(s, [
      { icon: I.clip, title: "Quotation", text: "Send a price or estimate first, then turn it into an invoice in one click." },
      { icon: I.file, title: "Proforma invoice", text: "Ask for payment before you supply the goods." },
      { icon: I.truck, title: "Delivery challan", text: "Move goods without a sale, such as job work or supply on approval." },
      { icon: I.minus, title: "Credit note", text: "Goods returned or price reduced. It goes into GSTR-1." },
      { icon: I.plus, title: "Debit note", text: "Billed too little? Add only the extra amount." },
      { icon: I.repeat, title: "Recurring invoice", text: "Rent or a monthly fee. A draft is made weekly, monthly, quarterly or yearly." },
      { icon: I.coins, title: "Advance receipt", text: "Money taken before the bill, with a receipt voucher." },
      { icon: I.cash, title: "Cash memo", text: "A cash purchase where the seller gave you no bill." },
    ], 4, 0.5, 1.42, 2.1, 1.65);
  }

  // 13. Payments ──────────────────────────────────────────────────────
  pres.addSection({ title: "Get paid" });
  {
    const s = add("Get paid");
    header(s, "Part 3  ·  Get paid", "Record payments and send receipts");
    list(s, [
      ["Record payment", " on the bill. It moves to Partly paid or Paid"],
      ["Receipt numbers", " run in order, RCPT-0001 onwards"],
      ["TDS deducted", " by your customer? Enter it and the bill still closes"],
      ["Paid at the counter?", " The app asks right after you issue"],
      ["Receipt PDF", " to print or send on WhatsApp"],
    ], { x: 0.5, y: 1.45, w: 5.0, h: 2.6, fontSize: 13, gap: 8 });
    ["UPI", "NEFT", "RTGS", "IMPS", "Cheque", "Card", "Cash"].forEach((m, i) =>
      chip(s, m, 0.5 + i * 0.73, 4.35, 0.65, SOFT, NAVY, 10.5));
    text(s, "Payment modes", { x: 0.5, y: 4.05, w: 3, h: 0.25, fontSize: 10.5, bold: true, color: MUTED });
    card(s, 5.95, 1.42, 3.55, 1.85);
    s.addImage({ data: S.receipts.data, x: 6.07, y: 1.55, w: 3.31, h: 3.31 * S.receipts.ratio });
    text(s, "Each receipt sits on its bill", { x: 6.1, y: 2.95, w: 3.3, h: 0.26, fontSize: 10.5, color: MUTED });
    card(s, 5.95, 3.5, 3.55, 1.38, AMBER_50, false);
    text(s, "Advance received?", { x: 6.15, y: 3.62, w: 3.2, h: 0.28, fontSize: 13, bold: true, color: AMBER });
    text(s, "Record it as an advance. A receipt voucher is made, and you adjust it against the bill later.", { x: 6.15, y: 3.92, w: 3.2, h: 0.9, fontSize: 11.5, color: BODY });
  }

  // 14. Bank to bills ─────────────────────────────────────────────────
  {
    const s = add("Get paid");
    header(s, "Part 3  ·  Get paid", "From bank statement to settled bills", true);
    [
      ["Upload", "Download your statement from net banking as Excel or CSV and upload it."],
      ["Match", "Each line is matched to an invoice, purchase bill, payment or expense."],
      ["Record", "Press Record receipt or Record payment, and the bill is updated."],
    ].forEach(([t, d], i) => {
      const x = 0.5 + i * 3.07;
      card(s, x, 1.42, 2.87, 1.15);
      numDot(s, i + 1, x + 0.18, 1.58, 0.38);
      text(s, t, { x: x + 0.68, y: 1.58, w: 2.0, h: 0.38, fontSize: 14, bold: true, color: NAVY, valign: "middle" });
      text(s, d, { x: x + 0.18, y: 2.02, w: 2.55, h: 0.5, fontSize: 10.5, color: BODY });
    });
    screen(s, S.bank, 0.5, 2.8, 3.1);
    rows(s, [
      { icon: I.check, title: "Record sure payments on bills", text: "One click records every line that matches a bill exactly." },
      { icon: I.rupee, title: "TDS spotted for you", text: "Customer kept TDS? The bill closes with the TDS noted." },
      { icon: I.shield, title: "No double entries", text: "Money already in your books? The line warns you first." },
    ], 3.9, 2.85, 5.6, 0.73, 0.44);
  }

  // 15. Purchases ─────────────────────────────────────────────────────
  pres.addSection({ title: "Buy and stock" });
  {
    const s = add("Buy and stock");
    header(s, "Part 4  ·  Buy and stock", "Purchase bills, expenses and input tax credit");
    list(s, [
      ["Purchase bills", " with the supplier's bill number, items and GST"],
      ["Supplier credit and debit notes", " on the same bill"],
      ["Payments made", " keep each vendor ledger right"],
      ["Expenses", " by category, with an ITC tick for credit you can claim"],
      ["Cash memos", " for cash purchases without a bill"],
    ], { x: 0.5, y: 1.45, w: 4.45, h: 2.75, fontSize: 12.5, gap: 7 });
    card(s, 0.5, 4.2, 4.45, 0.78, AMBER_50, false);
    s.addShape("ellipse", { x: 0.65, y: 4.36, w: 0.46, h: 0.46, fill: { color: AMBER }, line: { color: AMBER } });
    s.addImage({ data: IW.mic, x: 0.76, y: 4.47, w: 0.24, h: 0.24 });
    text(s, "“Bought 50 PVC pipes from Pune Pipes at 320 each plus 18% GST”", { x: 1.25, y: 4.27, w: 3.6, h: 0.64, fontSize: 11.5, italic: true, color: NAVY, valign: "middle" });
    screen(s, S.purchases, 5.2, 1.4, 4.3);
  }

  // 16. Stock ─────────────────────────────────────────────────────────
  {
    const s = add("Buy and stock");
    header(s, "Part 4  ·  Buy and stock", "Stock that moves with your bills");
    screen(s, S.stock, 0.5, 1.4, 5.0);
    rows(s, [
      { icon: I.pkg, title: "Sales and purchases", text: "Sales take stock out. Purchase bills bring it in." },
      { icon: I.repeat, title: "Cancelled bills", text: "Cancel a bill and the goods come back into stock." },
      { icon: I.clipCheck, title: "Adjust by hand", text: "Record damage, samples or a stock count." },
      { icon: I.bell, title: "Low stock alert", text: "Set a level for each item. The dashboard tells you when it drops." },
    ], 5.8, 1.45, 3.7, 0.88, 0.44);
  }

  // 17. GST returns ───────────────────────────────────────────────────
  pres.addSection({ title: "GST returns" });
  {
    const s = add("GST returns");
    header(s, "Part 5  ·  GST returns", "GST returns, ready for the portal every month");
    const flow = [
      ["Before you file", "A checklist of drafts, missing HSN codes and anything to fix first."],
      ["GSTR-1", "Download the JSON and upload it on the GST portal."],
      ["GSTR-2B match", "Upload the 2B file to see which supplier bills the portal has."],
      ["GSTR-3B", "Tax to pay, laid out like the portal form."],
      ["Mark as filed", "Save the ARN so you can see what is done."],
    ];
    flow.forEach(([t, d], i) => {
      const x = 0.5 + i * 1.84;
      card(s, x, 1.42, 1.64, 1.85);
      numDot(s, i + 1, x + 0.15, 1.58, 0.36);
      text(s, t, { x: x + 0.15, y: 2.03, w: 1.4, h: 0.3, fontSize: 12.5, bold: true, color: NAVY });
      text(s, d, { x: x + 0.15, y: 2.35, w: 1.4, h: 0.85, fontSize: 10.5, color: BODY });
    });
    text(s, "Also prepared for you", { x: 0.5, y: 3.5, w: 4, h: 0.28, fontSize: 12.5, bold: true, color: NAVY });
    const extra = ["IFF for QRMP filers", "CMP-08 and GSTR-4", "GSTR-9 annual return", "HSN summary", "GSTR-1 amendments", "PMT-06 challan"];
    let x = 0.5, y = 3.88;
    extra.forEach((e) => {
      const w = 0.3 + e.length * 0.075;
      if (x + w > 9.5) { x = 0.5; y += 0.42; }
      chip(s, e, x, y, w, TEAL_50, TEAL_D, 11);
      x += w + 0.14;
    });
    text(s, "The dashboard shows each return's due date, so nothing slips.", { x: 0.5, y: 4.72, w: 9, h: 0.28, fontSize: 11.5, italic: true, color: MUTED });
  }

  // 18. E-invoice and e-way bill ──────────────────────────────────────
  {
    const s = add("GST returns");
    header(s, "Part 5  ·  GST returns", "E-invoice and e-way bill");
    const cols = [
      [I.json, "E-invoice (IRN)", "For businesses above ₹5 crore turnover", [
        "Turn on e-invoicing in Company settings",
        "On an issued invoice, download the e-invoice JSON",
        "Upload it on the e-invoice portal",
        "Bring back the IRN and signed QR, or upload the portal's result file for many bills at once",
        "The IRN and QR print on your bill",
      ]],
      [I.truck, "E-way bill", "When goods move by road, rail or air", [
        "Add the transporter and vehicle on the invoice",
        "Download the e-way bill JSON",
        "Upload it on the e-way bill portal",
        "Type the e-way bill number back on the invoice",
      ]],
    ];
    cols.forEach(([img, t, sub, steps], i) => {
      const x = 0.5 + i * 4.65;
      card(s, x, 1.42, 4.35, 3.55);
      iconDot(s, img, x + 0.25, 1.62, 0.5);
      text(s, t, { x: x + 0.9, y: 1.6, w: 3.3, h: 0.3, fontSize: 15, bold: true, color: NAVY });
      text(s, sub, { x: x + 0.9, y: 1.9, w: 3.3, h: 0.26, fontSize: 11, color: MUTED });
      steps.forEach((st, j) => {
        const yy = 2.38 + j * 0.5;
        numDot(s, j + 1, x + 0.28, yy + 0.02, 0.28, TEAL_50, TEAL_D, 10.5);
        text(s, st, { x: x + 0.7, y: yy, w: 3.5, h: 0.48, fontSize: 11.5, color: BODY });
      });
    });
  }

  // 19. Reports ───────────────────────────────────────────────────────
  pres.addSection({ title: "Run the business" });
  {
    const s = add("Run the business");
    header(s, "Part 6  ·  Run the business", "Reports for you and your CA");
    screen(s, S.reports, 0.5, 1.4, 4.6);
    list(s, ["Sales register", "Purchase register", "Party ledgers", "Receivables aging", "Payables aging", "Profit and loss"],
      { x: 5.4, y: 1.45, w: 2.0, h: 2.3, fontSize: 12.5, gap: 5 });
    list(s, ["Payments received", "Payments made", "Expenses", "Cash memos", "Stock summary", "GSTR-1, 2B and 3B"],
      { x: 7.5, y: 1.45, w: 2.0, h: 2.3, fontSize: 12.5, gap: 5 });
    card(s, 5.4, 3.85, 4.1, 1.05, TEAL_50, false);
    s.addShape("ellipse", { x: 5.6, y: 4.1, w: 0.55, h: 0.55, fill: { color: TEAL }, line: { color: TEAL } });
    s.addImage({ data: IW.sheet, x: 5.73, y: 4.23, w: 0.29, h: 0.29 });
    text(s, "Download any report as Excel, CSV or PDF. Send your sales to Tally as XML.", { x: 6.35, y: 3.95, w: 3.0, h: 0.85, fontSize: 12, color: NAVY, valign: "middle" });
  }

  // 20. Team and businesses ───────────────────────────────────────────
  {
    const s = add("Run the business");
    header(s, "Part 6  ·  Run the business", "Bring in your team and your other businesses");
    tiles(s, [
      { icon: I.key, title: "Admin", text: "Runs the business day to day. Everything except the team, backups and deleting the business." },
      { icon: I.book, title: "Accountant / CA", text: "Sales, purchases, expenses, GST returns, banking and reports. Company settings stay with you." },
      { icon: I.receipt, title: "Billing staff", text: "Quotations, invoices, payments, customers and items. Purchases, accounts and GST stay hidden." },
    ], 3, 0.5, 1.42, 2.87, 1.9);
    card(s, 0.5, 3.6, 9, 1.05, TEAL_50, false);
    s.addShape("ellipse", { x: 0.75, y: 3.85, w: 0.55, h: 0.55, fill: { color: TEAL }, line: { color: TEAL } });
    s.addImage({ data: IW.building, x: 0.88, y: 3.98, w: 0.29, h: 0.29 });
    text(s, [
      { text: "More than one business? ", options: { bold: true, color: NAVY } },
      { text: "Add each GSTIN under Companies and switch from the top bar. Each business keeps its own bills, parties and reports." },
    ], { x: 1.5, y: 3.7, w: 7.8, h: 0.85, fontSize: 12.5, valign: "middle" });
  }

  // 21. Data and phone ────────────────────────────────────────────────
  {
    const s = add("Run the business");
    header(s, "Part 6  ·  Run the business", "Your data, safe on computer and phone");
    rows(s, [
      { icon: I.download, title: "Backup any time", text: "Download a ZIP of your bills, parties, items, payments and expenses as CSV files." },
      { icon: I.calendar, title: "Weekly backup by email", text: "Turn it on once and a backup arrives in your inbox every Sunday." },
      { icon: I.lock, title: "Lock books", text: "Lock a closed year once your CA is done, so filed figures stay as they are." },
      { icon: I.phone, title: "On your phone", text: "Open apnainvoice.com in Chrome and tap Install. The same account works on phone and computer." },
    ], 0.5, 1.45, 6.4, 0.88);
    phone(s, S.mDash, 7.55, 1.3, 1.72);
  }

  // 22. Help ──────────────────────────────────────────────────────────
  {
    const s = add("Run the business");
    header(s, "We are here to help", "Help from our team in India");
    tiles(s, [
      { icon: I.book, title: "Help inside the app", text: "Open Help from your account. Every screen is explained step by step, with examples." },
      { icon: I.mail, title: "Email support", text: "sales@datasofttechnologies.com. We reply within one business day." },
      { icon: I.call, title: "Call or WhatsApp", text: "+91 74286 93901, 9.30 am to 7 pm, Monday to Saturday. English and Hindi." },
      { icon: I.gift, title: "Refer a business", text: "Once 10 businesses have signed up with your code and issued their first invoice, you get 1 month of the plan at no charge. See Refer a friend in the account menu." },
    ], 2, 0.5, 1.42, 4.4, 1.6);
  }

  // 23. Close ─────────────────────────────────────────────────────────
  {
    const s = add("Run the business", "DARK");
    s.addShape("roundRect", { x: 0.6, y: 0.6, w: 1.9, h: 1.5, rectRadius: 0.12, fill: { color: WHITE }, line: { color: WHITE } });
    s.addImage({ data: logo, x: 0.7, y: 0.66, w: 1.7, h: 1.7 * 370 / 483 });
    text(s, "Make your first GST bill today", { x: 0.6, y: 2.45, w: 6.4, h: 0.7, fontSize: 34, bold: true, color: WHITE });
    text(s, "apnainvoice.com", { x: 0.6, y: 3.25, w: 6, h: 0.5, fontSize: 24, bold: true, color: AMBER_B });
    text(s, "No card required to sign up. Your team in India is a call or WhatsApp away.", { x: 0.6, y: 3.85, w: 6, h: 0.6, fontSize: 14, color: "C9D6E8" });
    text(s, "Datasoft Technologies  ·  Made in India", { x: 0.6, y: 4.98, w: 6, h: 0.3, fontSize: 11, color: "9FB3CC" });
    phone(s, S.mForm, 7.75, 0.65, 1.8);
  }

  await pres.writeFile({ fileName: OUT });

  // Set the theme palette to the brand so PowerPoint offers these colours.
  try {
    const { applyTheme } = require(process.env.PPTX_SKILL_THEME || "./apply_theme.js");
    await applyTheme(OUT, {
      name: "Apna Invoice", headFontFace: FONT, bodyFontFace: FONT,
      colors: { dk1: INK, lt1: WHITE, dk2: NAVY, lt2: SOFT, accent1: TEAL, accent2: AMBER_B, accent3: NAVY, accent4: TEAL_D, accent5: AMBER, accent6: "64748B", hlink: TEAL, folHlink: TEAL_D },
    });
  } catch (e) {
    if (process.env.PPTX_SKILL_THEME) throw e;
  }
  console.log("Saved:", OUT);
})().catch((e) => { console.error(e); process.exit(1); });
