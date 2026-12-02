// Fake Paystack API for local testing only. Start it, then run the app with
// PAYSTACK_API_BASE=http://localhost:3200 and any paystack_secret_key in settings.
//   /transaction/initialize -> "authorization_url" that sends the browser straight back to the callback
//   /transaction/verify/:ref -> success for the amount recorded at initialize (or ?short=1 to underpay)
import { createServer } from "node:http";

const amounts = new Map();
createServer((req, res) => {
  const url = new URL(req.url, "http://localhost");
  const send = (code, body) => {
    res.writeHead(code, { "Content-Type": "application/json" });
    res.end(JSON.stringify(body));
  };
  if (req.method === "POST" && url.pathname === "/transaction/initialize") {
    let raw = "";
    req.on("data", (c) => (raw += c));
    req.on("end", () => {
      const b = JSON.parse(raw);
      amounts.set(b.reference, b.amount);
      send(200, { status: true, data: { authorization_url: `http://localhost:3200/checkout?cb=${encodeURIComponent(b.callback_url)}`, reference: b.reference } });
    });
    return;
  }
  if (url.pathname === "/checkout") {
    res.writeHead(302, { Location: url.searchParams.get("cb") });
    return res.end();
  }
  const m = url.pathname.match(/^\/transaction\/verify\/(.+)$/);
  if (m) {
    const ref = decodeURIComponent(m[1]);
    if (!amounts.has(ref)) return send(404, { status: false, message: "Transaction reference not found" });
    const paid = ref.includes("SHORT") ? amounts.get(ref) - 100 : amounts.get(ref);
    return send(200, { status: true, data: { status: "success", amount: paid, reference: ref, customer: { email: "test@example.com" } } });
  }
  send(404, { status: false, message: "not found" });
}).listen(3200, () => console.log("mock paystack on :3200"));
