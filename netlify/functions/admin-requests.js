const { connectLambda, getStore } = require("@netlify/blobs");
const { verifyToken } = require("../lib/auth");

const STATUSES = ["new", "contacted", "completed"];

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

function readBody(event) {
  const raw = event.isBase64Encoded ? Buffer.from(event.body || "", "base64").toString("utf8") : event.body;
  return JSON.parse(raw || "{}");
}

function tokenFrom(event) {
  const header = event.headers.authorization || event.headers.Authorization || "";
  return header.replace(/^Bearer\s+/i, "");
}

function store() {
  return getStore("service-requests");
}

async function allRequests() {
  const requests = [];
  const listed = await store().list();
  await Promise.all(
    (listed.blobs || []).map(async (blob) => {
      const raw = await store().get(blob.key);
      if (!raw) {
        return;
      }
      try {
        requests.push(JSON.parse(raw));
      } catch (error) {
        // Skip a damaged record and keep the rest of the list.
      }
    })
  );
  requests.sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
  return requests;
}

exports.handler = async (event) => {
  connectLambda(event);
  if (!verifyToken(tokenFrom(event))) {
    return json(401, { error: "Sign in again." });
  }

  if (event.httpMethod === "GET") {
    try {
      return json(200, { requests: await allRequests() });
    } catch (error) {
      return json(502, { error: "Could not load service requests." });
    }
  }

  if (event.httpMethod === "PATCH") {
    let data;
    try {
      data = readBody(event);
    } catch (error) {
      return json(400, { error: "Invalid request" });
    }
    const id = String(data.id || "");
    const status = String(data.status || "");
    if (!/^[A-Za-z0-9_-]+$/.test(id) || !STATUSES.includes(status)) {
      return json(400, { error: "Invalid status update." });
    }
    const current = await store().get(id);
    if (!current) {
      return json(404, { error: "Request not found." });
    }
    const request = JSON.parse(current);
    request.status = status;
    await store().set(id, JSON.stringify(request));
    return json(200, { ok: true });
  }

  if (event.httpMethod === "DELETE") {
    const id = String((event.queryStringParameters || {}).id || "");
    if (!/^[A-Za-z0-9_-]+$/.test(id)) {
      return json(400, { error: "Invalid request." });
    }
    await store().delete(id);
    return json(200, { ok: true });
  }

  return json(405, { error: "Method not allowed" });
};
