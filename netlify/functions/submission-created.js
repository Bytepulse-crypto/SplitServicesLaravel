const { connectLambda, getStore } = require("@netlify/blobs");

function phoneDigits(phone) {
  let digits = String(phone || "").replace(/\D/g, "");
  if (digits.startsWith("0")) {
    digits = `92${digits.slice(1)}`;
  }
  return digits;
}

exports.handler = async (event) => {
  connectLambda(event);
  const body = JSON.parse(event.body || "{}");
  const submission = body.payload || body;
  const data = submission.data || {};
  const formName = submission.form_name || data["form-name"] || "";

  if (formName !== "service-request") {
    return { statusCode: 200, body: "ignored" };
  }

  const digits = phoneDigits(data.phone);
  const request = {
    id: String(submission.id || submission.number || Date.now()),
    name: data.name || "",
    phone: data.phone || "",
    service: data.service || "",
    area: data.area || "",
    message: data.message || "",
    status: "new",
    created_at: submission.created_at || new Date().toISOString(),
    tel: digits ? `tel:+${digits}` : "",
    whatsapp: digits ? `https://wa.me/${digits}` : "",
  };

  const store = getStore("service-requests");
  await store.set(request.id, JSON.stringify(request));

  return { statusCode: 200, body: "saved" };
};
