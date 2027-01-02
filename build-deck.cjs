// Builds the Apna Invoice presentation (PowerPoint).
//
// Screens come from the fictional demo business "Sharma Electricals, Pune"
// (public/brand/screens). Never use real customer data here. The price and the
// number of bills included are read from config/billing.php.
//
// Needs pptxgenjs, sharp, react, react-dom and react-icons. They are not
// app dependencies, so install them in any folder and point NODE_PATH at it:
//   NODE_PATH=/path/to/node_modules node build-deck.cjs
// Writes public/downloads/apna-invoice-getting-started.pptx. The number of
// slides is written on /help and /how-to-use: change it there too.

const fs = require("fs");
const path = require("path");
const pptxgen = require("pptxgenjs");
const sharp = require("sharp");
const JSZip = require("jszip");
const React = require("react");
const { renderToStaticMarkup } = require("react-dom/server");
const Lu = require("react-icons/lu");

const SCREENS = path.join(__dirname, "public/brand/screens");
const LOGO = path.join(__dirname, "public/brand/apna-invoice-logo-512.png");
const OUT = path.join(__dirname, "public/downloads/apna-invoice-getting-started.pptx");

const billing = fs.readFileSync(path.join(__dirname, "config/billing.php"), "utf8");
const setting = (name) => Number(billing.match(new RegExp(`'${name}', (\\d+)`))[1]);
const PRICE = setting("BILLING_PRICE"), BILLS = setting("BILLING_INCLUDED_INVOICES"), QUOTES = setting("BILLING_INCLUDED_QUOTATIONS");
const YEAR = setting("BILLING_YEARLY_PRICE"), RS = (n) => `₹${n.toLocaleString("en-IN")}`;

// One colour family, as on the website: deep teal, with amber for emphasis.
const THEME = {
  name: "Apna Invoice",
  colors: {
    dk1: "1F2937", lt1: "FFFFFF", dk2: "114E55", lt2: "EEF8F9", accent1: "167C88", accent2: "FBBF24",
    accent3: "0B3A40", accent4: "D4EEF1", accent5: "B45309", accent6: "6B7280", hlink: "167C88", folHlink: "114E55",
  },
};
const FONT = "Calibri";
const PX = { shadow: "0B3A40", icon: "167C88", iconOnDark: "FBBF24" };

const pres = new pptxgen();
pres.layout = "LAYOUT_WIDE"; // 13.33 x 7.5
pres.author = "Datasoft Technologies";
pres.company = "Datasoft Technologies";
pres.title = "Apna Invoice: GST billing software for Indian businesses";
pres.subject = "GST invoices, payments, stock, bank reconciliation and GST returns";
pres.theme = { headFontFace: FONT, bodyFontFace: FONT };
const C = pres.SchemeColor;
const INK = C.text1, WHITE = C.background1, DEEP = C.text2, PALE = C.background2, TEAL = C.accent1, AMBER = C.accent2, NIGHT = C.accent3, MIST = C.accent4, BURNT = C.accent5, MUTED = C.accent6;

const b64 = (buf, mime) => `${mime};base64,` + buf.toString("base64");

/** One screen as a JPEG. `box` crops to a part of it. */
async function shot(name, box, width = 1700) {
  let img = sharp(path.join(SCREENS, `${name}-2x.webp`));
  const m = await img.metadata();
  box = box || { left: 0, top: 0, width: m.width, height: Math.min(m.height, m.width > m.height ? 1600 : m.height) };
  const buf = await img.extract(box).resize({ width: Math.min(width, box.width) }).jpeg({ quality: 84, mozjpeg: true }).toBuffer();
  return { data: b64(buf, "image/jpeg"), ratio: box.height / box.width };
}

async function icon(Comp, color) {
  const svg = renderToStaticMarkup(React.createElement(Comp, { color: "#" + color, size: 256, strokeWidth: 2 }));
  return b64(await sharp(Buffer.from(svg)).png().toBuffer(), "image/png");
}

const shadow = () => ({ type: "outer", color: PX.shadow, opacity: 0.16, blur: 14, offset: 3, angle: 90 });

function text(s, t, o) {
  s.addText(t, Object.assign({ color: INK, fontSize: 16, margin: 0, isTextBox: true, valign: "top" }, o));
}

function box(s, x, y, w, h, fill = WHITE, lifted = false) {
  s.addShape("roundRect", { x, y, w, h, rectRadius: 0.12, fill: { color: fill }, line: { color: fill === WHITE ? MIST : fill, width: 1 }, shadow: lifted ? shadow() : undefined });
}

/** A computer screen, full width of `w`. */
function screen(s, img, x, y, w, alt) {
  const h = w * img.ratio;
  s.addShape("rect", { x, y, w, h, fill: { color: WHITE }, line: { color: MIST, width: 1 }, shadow: shadow() });
  s.addImage({ data: img.data, x, y, w, h, altText: alt });
  return h;
}

function phone(s, img, x, y, w, alt, edge = NIGHT) {
  const pad = 0.08, h = (w - 2 * pad) * img.ratio + 2 * pad;
  s.addShape("roundRect", { x, y, w, h, rectRadius: 0.22, fill: { color: edge }, line: { color: edge }, shadow: shadow() });
  s.addImage({ data: img.data, x: x + pad, y: y + pad, w: w - 2 * pad, h: h - 2 * pad, altText: alt });
}

function dot(s, img, x, y, d = 0.62, fill = PALE) {
  s.addShape("ellipse", { x, y, w: d, h: d, fill: { color: fill }, line: { color: fill } });
  const p = d * 0.25;
  s.addImage({ data: img, x: x + p, y: y + p, w: d - 2 * p, h: d - 2 * p, altText: "" });
}

function number(s, n, x, y, d = 0.5, fill = TEAL, color = WHITE) {
  s.addText(String(n), { shape: "ellipse", x, y, w: d, h: d, fill: { color: fill }, color, bold: true, fontSize: d * 32, align: "center", valign: "middle", margin: 0 });
}

/** Numbered steps, one under the other. */
function steps(s, items, x, y, w, gap) {
  items.forEach((t, i) => {
    number(s, i + 1, x, y + i * gap);
    text(s, t, { x: x + 0.72, y: y + i * gap - 0.12, w: w - 0.72, h: 0.74, fontSize: 16, valign: "middle" });
  });
}

/** Icon, bold name and a line, one under the other. */
function rows(s, items, x, y, w, gap) {
  items.forEach(([img, name, line], i) => {
    dot(s, img, x, y + i * gap);
    text(s, name, { x: x + 0.85, y: y + i * gap - 0.03, w: w - 0.85, h: 0.34, fontSize: 18, bold: true, color: DEEP });
    text(s, line, { x: x + 0.85, y: y + i * gap + 0.32, w: w - 0.85, h: gap - 0.36, fontSize: 15 });
  });
}

/** Cards in a grid. */
function cards(s, items, cols, x, y, w, h, gap = 0.3) {
  items.forEach(([img, name, line], i) => {
    const cx = x + (i % cols) * (w + gap), cy = y + Math.floor(i / cols) * (h + gap);
    box(s, cx, cy, w, h, PALE);
    dot(s, img, cx + 0.25, cy + 0.25, 0.6, WHITE);
    text(s, name, { x: cx + 1.02, y: cy + 0.25, w: w - 1.2, h: 0.6, fontSize: 18, bold: true, color: DEEP, valign: "middle" });
    text(s, line, { x: cx + 0.25, y: cy + 1.02, w: w - 0.5, h: h - 1.15, fontSize: 15 });
  });
}

(async () => {
  const names = {
    mic: "LuMic", wifi: "LuWifiOff", bank: "LuLandmark", check: "LuClipboardCheck", rupee: "LuIndianRupee", receipt: "LuReceiptIndianRupee", wallet: "LuWallet",
    cart: "LuShoppingCart", pkg: "LuPackage", file: "LuFileText", fileCheck: "LuFileCheck", truck: "LuTruck", minus: "LuFileMinus", plus: "LuFilePlus",
    repeat: "LuRepeat", chat: "LuMessageCircle", mail: "LuMail", link: "LuLink", print: "LuPrinter", users: "LuUsers", book: "LuBookOpen", bell: "LuBell",
    sheet: "LuFileSpreadsheet", call: "LuPhone", globe: "LuGlobe", key: "LuKeyRound", clip: "LuClipboardList", scale: "LuScale", minusCircle: "LuCircleMinus",
  };
  const I = {}, A = {};
  for (const [k, n] of Object.entries(names)) { I[k] = await icon(Lu[n], PX.icon); A[k] = await icon(Lu[n], PX.iconOnDark); }

  const S = {
    dash: await shot("dashboard"), speak: await shot("speak-bill", { left: 560, top: 236, width: 1440, height: 1130 }), bank: await shot("bank", { left: 456, top: 260, width: 2104, height: 1325 }),
    filing: await shot("filing-centre", { left: 456, top: 130, width: 2104, height: 1325 }), form: await shot("invoice-form", { left: 456, top: 130, width: 2104, height: 1325 }),
    purchases: await shot("purchases", { left: 456, top: 130, width: 2104, height: 1150 }), stock: await shot("stock", { left: 456, top: 130, width: 2104, height: 1180 }),
    gstr1: await shot("gstr1", { left: 456, top: 130, width: 2104, height: 1325 }), reports: await shot("reports", { left: 456, top: 130, width: 2104, height: 1325 }),
    mDash: await shot("m-dashboard", null, 640), mPaid: await shot("m-invoice-paid", null, 640), mForm: await shot("m-invoice-form", null, 640), mParties: await shot("m-parties", null, 640),
  };
  const logo = b64(await sharp(LOGO).extract({ left: 14, top: 70, width: 483, height: 370 }).png().toBuffer(), "image/png");
  const LR = 370 / 483;

  // ── Layouts ────────────────────────────────────────────────────────
  const footer = (color) => ({ text: { text: "Apna Invoice, GST billing software  |  apnainvoice.com", options: { x: 0.6, y: 6.98, w: 8, h: 0.28, fontSize: 11, color, margin: 0, valign: "middle" } } });
  const title = (o) => ({ placeholder: { options: Object.assign({ name: "title", type: "title", x: 0.6, y: 0.5, w: 12.1, h: 0.85, fontSize: 36, bold: true, color: DEEP, margin: 0, valign: "middle", align: "left" }, o), text: "Title" } });
  pres.defineSlideMaster({ title: "Title and content", background: { color: WHITE }, objects: [title(), footer(MUTED)], slideNumber: { x: 12.0, y: 6.98, w: 0.73, h: 0.28, fontSize: 11, color: MUTED, align: "right" } });
  pres.defineSlideMaster({ title: "Cover", background: { color: NIGHT }, objects: [title({ x: 0.7, y: 2.6, w: 5.6, h: 1.75, fontSize: 44, color: WHITE, valign: "top" })] });
  pres.defineSlideMaster({ title: "Part", background: { color: DEEP }, objects: [title({ x: 0.7, y: 0.75, w: 11.9, h: 0.9, fontSize: 40, color: WHITE })], slideNumber: { x: 12.0, y: 6.98, w: 0.73, h: 0.28, fontSize: 11, color: MIST, align: "right" } });

  const add = (section, heading, notes, masterName = "Title and content") => {
    const s = pres.addSlide({ masterName, sectionTitle: section });
    s.addText(heading, { placeholder: "title" });
    s.addNotes(notes);
    return s;
  };
  const logoCard = (s, x, y, w) => {
    s.addShape("roundRect", { x, y, w, h: w * LR + 0.1, rectRadius: 0.14, fill: { color: WHITE }, line: { color: WHITE } });
    s.addImage({ data: logo, x: x + 0.12, y: y + 0.12, w: w - 0.24, h: (w - 0.24) * LR, altText: "Apna Invoice" });
  };

  // 1 ─────────────────────────────────────────────────────────────────
  let P = "Why Apna Invoice";
  pres.addSection({ title: P });
  {
    const s = add(P, "GST billing software for Indian businesses", "Apna Invoice makes GST bills, tracks payments and stock, and prepares GST returns. The first part of this presentation is what sets it apart. The second part is how to use it.", "Cover");
    logoCard(s, 0.7, 0.7, 1.95);
    text(s, "Invoices, payments, stock, bank reconciliation and GST returns in one account.", { x: 0.7, y: 4.5, w: 5.0, h: 0.95, fontSize: 20, color: MIST });
    text(s, "apnainvoice.com", { x: 0.7, y: 6.3, w: 5, h: 0.4, fontSize: 18, bold: true, color: AMBER });
    screen(s, S.dash, 6.6, 1.35, 6.1, "Apna Invoice dashboard on a computer");
    phone(s, S.mDash, 11.05, 2.75, 1.75, "Apna Invoice dashboard on a phone", TEAL);
  }

  // 2 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Billing, payments, stock and GST in one place", "You enter a sale or a purchase once. The payment due, the stock and the GST figures come from the same entry.");
    cards(s, [
      [I.receipt, "GST invoices", "Tax invoices, quotations, proforma, delivery challans, credit and debit notes."],
      [I.wallet, "Payments", "Receipts, part payments, advances, TDS and a UPI QR code on the bill."],
      [I.cart, "Purchases", "Supplier bills, expenses and cash memos, with your input tax credit."],
      [I.pkg, "Stock", "Goes down when you sell and up when you buy. Low items show on the dashboard."],
      [I.bank, "Bank reconciliation", "Your bank statement matched with your bills, payments and expenses."],
      [I.fileCheck, "GST returns", "GSTR-1 file, GSTR-2B match, GSTR-3B figures, e-invoice and e-way bill files."],
    ], 3, 0.6, 1.75, 3.84, 2.3);
  }

  // 3 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Five reasons to pick Apna Invoice", "These five are covered on the next slides, one by one. The fifth, the price, is near the end.");
    [
      [A.mic, "Speak the bill", "Say it in English or Hindi and the form fills in."],
      [A.wifi, "Works offline", "Keep billing without internet. Bills are sent when the connection is back."],
      [A.bank, "Bank to books", "Record payments straight from the bank statement."],
      [A.check, "Checked before you file", "See what to correct before the GST return goes in."],
      [A.rupee, "One simple price", `₹${PRICE} a month with GST, for every feature.`],
    ].forEach(([img, name, line], i) => {
      const w = 2.26, x = 0.6 + i * (w + 0.2);
      box(s, x, 1.85, w, 4.0, DEEP);
      dot(s, img, x + 0.28, 2.15, 0.9, NIGHT);
      text(s, name, { x: x + 0.28, y: 3.3, w: w - 0.5, h: 0.85, fontSize: 21, bold: true, color: WHITE });
      text(s, line, { x: x + 0.28, y: 4.25, w: w - 0.5, h: 1.75, fontSize: 16, color: MIST });
    });
  }

  // 4 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Speak the bill in English or Hindi", "Useful at a busy counter, or for anyone who finds typing slow. Nothing is saved until you have checked the form. It works in Chrome, Edge and Safari.");
    [
      ["In English", "“Sold 3 ceiling fans to Patil Constructions for 2,950 each with GST 18%”"],
      ["In Hindi", "“Sharma Traders ko 5 kilo sugar 48 rupaye kilo ke hisab se diya hai, bill bana do”"],
    ].forEach(([who, said], i) => {
      const y = 1.75 + i * 1.75;
      box(s, 0.6, y, 5.5, 1.5, PALE);
      dot(s, I.mic, 0.85, y + 0.25, 0.7, WHITE);
      text(s, who, { x: 1.8, y: y + 0.2, w: 4.1, h: 0.3, fontSize: 14, bold: true, color: TEAL });
      text(s, said, { x: 1.8, y: y + 0.52, w: 4.1, h: 0.85, fontSize: 17, color: DEEP });
    });
    text(s, "The party, items, price and GST are filled in. You check, then save. Quotations, purchases and cash memos have the same button.", { x: 0.6, y: 5.35, w: 5.5, h: 1.1, fontSize: 16 });
    screen(s, S.speak, 6.55, 1.75, 6.15, "Speak the bill: the sentence heard and the bill it makes");
  }

  // 5 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Keep billing when the internet is down", "Sign in once with internet on each computer or phone. The invoice gets its number when it is sent, so the series never breaks. Editing old bills, PDFs and GST returns need internet.");
    [
      ["Make the bill", "Customers and items are kept on the device. Press Save and issue as usual."],
      ["Give a slip", "Print estimate gives the waiting customer the items and the total."],
      ["It sends itself", "When the internet is back, the bill is sent, gets its number and is issued."],
    ].forEach(([name, line], i) => {
      const x = 0.6 + i * 3.1;
      box(s, x, 1.85, 2.85, 3.0, PALE);
      number(s, i + 1, x + 0.28, 2.15, 0.62);
      text(s, name, { x: x + 0.28, y: 2.98, w: 2.3, h: 0.4, fontSize: 20, bold: true, color: DEEP });
      text(s, line, { x: x + 0.28, y: 3.45, w: 2.3, h: 1.3, fontSize: 15 });
    });
    text(s, "Quotations, customers, items, expenses, cash memos, purchases and payments work the same way.", { x: 0.6, y: 5.25, w: 8.9, h: 0.7, fontSize: 17, color: DEEP });
    phone(s, S.mForm, 10.3, 1.65, 2.35, "New invoice on a phone");
  }

  // 6 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Record payments from your bank statement", "Download the statement from net banking and upload it as it is. If the PDF has a password, type it while uploading. Nothing is recorded until you press the button.");
    screen(s, S.bank, 0.6, 1.75, 7.3, "Bank statement lines matched with receipts, payments and expenses");
    rows(s, [
      [I.sheet, "PDF, Excel or CSV", "As downloaded from HDFC, SBI, ICICI, Axis, Kotak and other banks."],
      [I.receipt, "Money in settles the bill", "The unpaid invoice shows on the line. Press Record receipt."],
      [I.minusCircle, "Money out is sorted", "Bank charges, rent, salary and fuel are recognised for you to confirm."],
    ], 8.3, 1.85, 4.4, 1.5);
  }

  // 7 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "See what to correct before you file GST", "The filing centre lists what a CA would check first, and each item opens the page that fixes it. Filing itself is done on the GST portal by you or your CA.");
    rows(s, [
      [I.clip, "Before you file", "Drafts left behind, missing HSN codes and customer GSTINs that are wrong."],
      [I.scale, "GSTR-2B match", "Which supplier bills the portal has, and which are missing."],
      [I.bell, "Due dates", "GSTR-1 and GSTR-3B dates on the dashboard, monthly or quarterly."],
    ], 0.6, 1.85, 4.4, 1.5);
    screen(s, S.filing, 5.4, 1.75, 7.3, "GST filing centre with GSTR-1, GSTR-2B and GSTR-3B");
  }

  // 8 ─────────────────────────────────────────────────────────────────
  P = "How to use it";
  pres.addSection({ title: P });
  {
    const s = add(P, "How to use Apna Invoice", "Steps 1 and 2 are enough to send the first bill today. Come back to the rest as needed.", "Part");
    [["Set up", "Business, customers and items"], ["Make the bill", "GST invoice, quotation or challan"], ["Get paid", "WhatsApp, reminders, receipts"], ["Buy and keep stock", "Purchases, expenses, stock"], ["File GST", "GSTR-1, 2B, 3B, e-invoice"], ["See the books", "Reports for you and your CA"]]
      .forEach(([name, line], i) => {
        const x = 0.7 + (i % 3) * 4.05, y = 2.6 + Math.floor(i / 3) * 2.1;
        number(s, i + 1, x, y, 0.8, AMBER, NIGHT);
        text(s, name, { x: x + 1.05, y: y - 0.02, w: 2.8, h: 0.42, fontSize: 22, bold: true, color: WHITE });
        text(s, line, { x: x + 1.05, y: y + 0.42, w: 2.7, h: 0.75, fontSize: 16, color: MIST });
      });
  }

  // 9 ─────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Set up your business in a few minutes", "Only the business name and state are needed to begin. An unregistered business can leave GSTIN blank. Customers, suppliers and items can be brought in from Excel.");
    steps(s, [
      "Sign up on apnainvoice.com with your name, mobile number and email, or continue with Google.",
      "Enter the business name and state. Type your GSTIN and the state fills in from it.",
      "Add the address, logo, bank account and UPI ID, so they print on every bill.",
      "Add customers and items one by one, or import them from Excel.",
      "Used other software this year? Enter the next bill number, so your series goes on.",
    ], 0.6, 1.85, 8.6, 0.95);
    phone(s, S.mParties, 10.3, 1.65, 2.35, "Customer list on a phone");
  }

  // 10 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Make a GST invoice", "A draft can be edited freely. Once issued, the number and amounts are locked, as GST rules ask. To correct an issued bill, use a credit note, or cancel it if it is unpaid.");
    steps(s, [
      "Press New, then New invoice.",
      "Pick the customer, or add one on the spot.",
      "Add items with HSN or SAC code, quantity, rate and GST, or scan the barcode.",
      "Check the total. The tax is worked out as you type.",
      "Press Save and issue. The bill gets its number.",
    ], 0.6, 1.85, 4.55, 0.95);
    screen(s, S.form, 5.5, 1.75, 7.2, "New invoice form with items, HSN codes, GST rate and total");
  }

  // 11 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "CGST, SGST or IGST is decided for you", "The place of supply decides the tax. The total is the same either way.");
    [["Same state", "Maharashtra to Maharashtra", "₹900 + ₹900", "CGST + SGST"], ["Another state", "Maharashtra to Karnataka", "₹1,800", "IGST"]].forEach(([name, route, sum, tax], i) => {
      const x = 0.6 + i * 6.2;
      box(s, x, 1.75, 5.9, 2.75, PALE);
      text(s, name, { x: x + 0.4, y: 2.0, w: 5, h: 0.4, fontSize: 20, bold: true, color: DEEP });
      text(s, route, { x: x + 0.4, y: 2.42, w: 5, h: 0.35, fontSize: 16 });
      text(s, sum, { x: x + 0.4, y: 2.85, w: 5.2, h: 0.9, fontSize: 48, bold: true, color: TEAL });
      text(s, `${tax} on ₹10,000 at 18%`, { x: x + 0.4, y: 3.85, w: 5, h: 0.35, fontSize: 16 });
    });
    [["Ship to another address", "The delivery state decides the tax on goods."], ["Reverse charge", "The bill carries the line the rules ask for."], ["Composition dealer", "You get a bill of supply, with no tax on it."]].forEach(([name, line], i) => {
      const x = 0.6 + i * 4.13;
      text(s, name, { x, y: 4.95, w: 3.8, h: 0.35, fontSize: 18, bold: true, color: DEEP });
      text(s, line, { x, y: 5.33, w: 3.7, h: 0.75, fontSize: 16 });
    });
  }

  // 12 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Send the bill and get paid", "The customer opens the link without an account. It works for 30 days. Email reminders go out after the due date. WhatsApp reminders are sent by you, in one tap.");
    cards(s, [
      [I.chat, "WhatsApp", "The message and bill link are ready. Press send."],
      [I.mail, "Email", "The PDF goes as an attachment."],
      [I.print, "Print", "A4 with copies, or 80 mm thermal slip at the counter."],
      [I.rupee, "UPI QR code", "Add your UPI ID and customers scan the bill to pay."],
      [I.bell, "Reminders", "Overdue bills are followed up by email on their own."],
      [I.wallet, "Receipts", "Record full or part payment. A numbered receipt is made."],
    ], 3, 0.6, 1.75, 2.95, 2.3, 0.25);
    phone(s, S.mPaid, 10.5, 1.65, 2.25, "A part-paid invoice on a phone with Record payment");
  }

  // 13 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Every other document your business needs", "Each has its own number series. Quotations, proforma invoices and challans turn into an invoice in one click. Repeat bills are made as drafts for you to check.");
    cards(s, [
      [I.clip, "Quotation", "Send the price first. Turn it into an invoice when the customer agrees."],
      [I.file, "Proforma", "Ask for payment before you supply."],
      [I.truck, "Delivery challan", "Goods sent for job work or on approval."],
      [I.wallet, "Advance receipt", "Money taken before the bill, with a receipt voucher."],
      [I.minus, "Credit note", "Goods returned, or the price came down."],
      [I.plus, "Debit note", "Billed too little? Add the extra amount."],
      [I.repeat, "Repeat invoice", "Rent or a monthly fee, made as a draft on the date."],
      [I.receipt, "Cash memo", "A cash purchase where the seller gave no bill."],
    ], 4, 0.6, 1.75, 2.84, 2.3, 0.25);
  }

  // 14 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Enter purchases and claim your input tax credit", "The supplier's state is read from the GSTIN. Credit blocked under Section 17(5) is kept out of GSTR-3B. A bill unpaid for 180 days is shown for reversal.");
    steps(s, [
      "Go to Purchase invoices and press New purchase invoice.",
      "Pick the supplier. Enter their bill number, date, items and GST.",
      "Record what you pay. The supplier ledger stays right.",
      "Enter rent, salary, electricity and fuel under Expenses.",
    ], 0.6, 1.85, 4.55, 1.1);
    screen(s, S.purchases, 5.5, 1.75, 7.2, "Purchase invoices with amounts payable and input credit");
  }

  // 15 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Stock that moves with your bills", "Stock is optional and is turned on item by item. Opening stock for many items can be filled in the Excel import.");
    screen(s, S.stock, 0.6, 1.75, 7.3, "Stock summary with opening, in, out, closing and value");
    rows(s, [
      [I.minus, "Sell", "Issuing an invoice takes stock out. Cancelling brings it back."],
      [I.plus, "Buy", "A purchase invoice brings stock in."],
      [I.clip, "Count", "Enter damage or a count difference, with the reason."],
      [I.bell, "Reorder", "Items below your level show on the dashboard."],
    ], 8.3, 1.8, 4.4, 1.18);
  }

  // 16 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "GSTR-1, GSTR-2B and GSTR-3B every month", "For monthly filers, GSTR-1 is due by the 11th and GSTR-3B by the 20th. Quarterly filers get the IFF file and PMT-06 figure, composition dealers get CMP-08, and GSTR-9 is ready for the year.");
    screen(s, S.gstr1, 0.6, 1.75, 7.3, "GSTR-1 summary with tables and the JSON file for the portal");
    steps(s, [
      "Open the Filing centre and pick the month or quarter.",
      "Clear the Before you file list.",
      "Download the GSTR-1 JSON and upload it on the GST portal.",
      "Upload GSTR-2B and check the credit.",
      "Copy the GSTR-3B figures to the portal and pay.",
    ], 8.3, 1.85, 4.4, 0.95);
  }

  // 17 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "E-invoice and e-way bill files", "E-invoicing applies above ₹5 crore turnover. An e-way bill is generally needed above ₹50,000. Both files are uploaded with your own login on the government portal.");
    [
      [I.fileCheck, "E-invoice", ["Turn on e-invoicing in Company settings.", "Download the JSON for one bill or the whole month.", "Upload it on the e-invoice portal.", "Upload the result. The IRN and QR code print on the bill."]],
      [I.truck, "E-way bill", ["Add the vehicle or transporter on the invoice.", "Download the JSON.", "Upload it on the e-way bill portal.", "Save the e-way bill number on the invoice."]],
    ].forEach(([img, name, list], i) => {
      const x = 0.6 + i * 6.2;
      box(s, x, 1.75, 5.9, 4.75, PALE);
      dot(s, img, x + 0.35, 2.05, 0.75, WHITE);
      text(s, name, { x: x + 1.35, y: 2.05, w: 4, h: 0.75, fontSize: 24, bold: true, color: DEEP, valign: "middle" });
      steps(s, list, x + 0.4, 3.15, 5.2, 0.8);
    });
  }

  // 18 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Reports for you, access for your CA", "Each person signs in with their own account. Every report downloads as Excel, CSV or PDF, and sales can go to your CA's accounting software as XML.");
    screen(s, S.reports, 0.6, 1.75, 6.9, "Profit and loss report");
    rows(s, [
      [I.book, "Reports", "Profit and loss, party ledgers, day book, sales and purchase registers, payments due, stock and GST."],
      [I.key, "Accountant or CA", "Sales, purchases, GST, bank and reports. Not your settings."],
      [I.users, "Billing staff", "Bills, payments, customers and items. Not your accounts."],
    ], 7.9, 1.85, 4.8, 1.5);
  }

  // 19 ────────────────────────────────────────────────────────────────
  P = "Price and help";
  pres.addSection({ title: P });
  {
    const s = add(P, "One plan, every feature", `The first ${BILLS} invoices and ${QUOTES} quotations come with the account. After that the subscription is ₹${PRICE} a month or ${RS(YEAR)} a year, GST included. The yearly plan saves ${RS(PRICE * 12 - YEAR)}. It does not renew by itself. Old bills, drafts and reports stay open if it ends.`);
    box(s, 0.6, 1.75, 5.9, 4.6, DEEP);
    text(s, `₹${PRICE}`, { x: 1.05, y: 2.1, w: 5, h: 1.35, fontSize: 88, bold: true, color: AMBER, valign: "middle" });
    text(s, `a month, or ${RS(YEAR)} a year. GST included.`, { x: 1.05, y: 3.5, w: 5, h: 0.45, fontSize: 22, color: WHITE });
    text(s, `The first ${BILLS} invoices and ${QUOTES} quotations are included with your account. No card required to sign up.`, { x: 1.05, y: 4.4, w: 4.9, h: 1.3, fontSize: 18, color: MIST });
    rows(s, [
      [I.check, "Nothing held back", "GST returns, stock, bank and voice billing are all in it."],
      [I.users, "All your businesses and team", "Each GSTIN keeps its own bills and reports."],
      [I.receipt, "GST invoice for your payment", "From Datasoft Technologies, by email."],
      [I.repeat, "Save on the yearly plan", `₹${PRICE * 12 - YEAR} less than 12 monthly payments.`],
    ], 7.0, 1.85, 5.7, 1.18);
  }

  // 20 ────────────────────────────────────────────────────────────────
  {
    const s = add(P, "Make your first GST bill today", "Help is in English and Hindi, 9.30 am to 7 pm, Monday to Saturday.", "Cover");
    logoCard(s, 0.7, 0.7, 1.95);
    [[A.globe, "apnainvoice.com"], [A.call, "+91 74286 93901, call or WhatsApp"], [A.mail, "sales@datasofttechnologies.com"]].forEach(([img, line], i) => {
      dot(s, img, 0.7, 4.5 + i * 0.68, 0.5, DEEP);
      text(s, line, { x: 1.4, y: 4.5 + i * 0.68, w: 5, h: 0.5, fontSize: 18, color: WHITE, valign: "middle" });
    });
    text(s, "Made in India by Datasoft Technologies", { x: 0.7, y: 6.75, w: 6, h: 0.3, fontSize: 13, color: MIST });
    screen(s, S.form, 6.9, 1.6, 5.8, "New GST invoice on a computer");
    phone(s, S.mPaid, 11.0, 2.7, 1.8, "GST invoice on a phone", TEAL);
  }

  await pres.writeFile({ fileName: OUT });

  // pptxgenjs cannot write theme colours, so put ours in the file.
  const zip = await JSZip.loadAsync(fs.readFileSync(OUT));
  for (const f of Object.keys(zip.files).filter((n) => /^ppt\/theme\/theme\d+\.xml$/.test(n))) {
    const scheme = Object.entries(THEME.colors).map(([k, v]) => `<a:${k}><a:srgbClr val="${v}"/></a:${k}>`).join("");
    const xml = await zip.file(f).async("string");
    zip.file(f, xml.replace(/<a:clrScheme[\s\S]*?<\/a:clrScheme>/, `<a:clrScheme name="${THEME.name}">${scheme}</a:clrScheme>`).replace(/(<a:theme [^>]*name=")[^"]*/, `$1${THEME.name}`));
  }
  fs.writeFileSync(OUT, await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE" }));
  console.log("Saved:", OUT);
})().catch((e) => { console.error(e); process.exit(1); });
