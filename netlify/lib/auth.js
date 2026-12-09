const crypto = require("crypto");

function safeEqual(left, right) {
  const a = Buffer.from(String(left));
  const b = Buffer.from(String(right));
  if (a.length !== b.length) {
    return false;
  }
  return crypto.timingSafeEqual(a, b);
}

function signToken(payload) {
  const body = Buffer.from(JSON.stringify(payload)).toString("base64url");
  const signature = crypto.createHmac("sha256", process.env.ADMIN_SECRET).update(body).digest("base64url");
  return `${body}.${signature}`;
}

function verifyToken(token) {
  if (!token || !process.env.ADMIN_SECRET) {
    return false;
  }
  const [body, signature] = String(token).split(".");
  if (!body || !signature) {
    return false;
  }
  const expected = crypto.createHmac("sha256", process.env.ADMIN_SECRET).update(body).digest("base64url");
  if (!safeEqual(signature, expected)) {
    return false;
  }
  try {
    const payload = JSON.parse(Buffer.from(body, "base64url").toString("utf8"));
    return payload.sub === "admin" && Number(payload.exp) > Date.now();
  } catch (error) {
    return false;
  }
}

module.exports = { safeEqual, signToken, verifyToken };
