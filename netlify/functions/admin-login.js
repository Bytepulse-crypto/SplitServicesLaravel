const { safeEqual, signToken } = require("../lib/auth");

function json(statusCode, body) {
  return {
    statusCode,
    headers: {
      "Content-Type": "application/json",
      "Cache-Control": "no-store",
    },
    body: JSON.stringify(body),
  };
}

exports.handler = async (event) => {
  if (event.httpMethod !== "POST") {
    return json(405, { error: "Method not allowed" });
  }

  if (!process.env.ADMIN_EMAIL || !process.env.ADMIN_PASSWORD || !process.env.ADMIN_SECRET) {
    return json(500, { error: "Admin login is not configured yet." });
  }

  let data = {};
  try {
    const raw = event.isBase64Encoded ? Buffer.from(event.body || "", "base64").toString("utf8") : event.body;
    data = JSON.parse(raw || "{}");
  } catch (error) {
    return json(400, { error: "Invalid request" });
  }

  const email = String(data.email || "").trim().toLowerCase();
  const password = String(data.password || "");
  const emailOk = safeEqual(email, String(process.env.ADMIN_EMAIL).trim().toLowerCase());
  const passwordOk = safeEqual(password, String(process.env.ADMIN_PASSWORD));

  if (!emailOk || !passwordOk) {
    return json(401, { error: "That email or password is incorrect." });
  }

  return json(200, {
    token: signToken({ sub: "admin", exp: Date.now() + 12 * 60 * 60 * 1000 }),
  });
};
