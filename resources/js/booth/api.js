/**
 * Minimal JSON POST helper for the kiosk access endpoints. Returns the HTTP
 * status and the parsed envelope instead of throwing, because the caller needs
 * to read field-level validation messages (wrong PIN / bad voucher).
 */
export async function postJson(url, payload) {
  try {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(payload),
    });

    const json = await response.json().catch(() => null);
    return { response, json };
  } catch (error) {
    return { response: null, json: null, error };
  }
}

/** First field message from the API envelope, or its top-level message. */
export function errorMessage(json, field) {
  const fields = json?.error?.fields;
  if (field && fields && Array.isArray(fields[field]) && fields[field].length) {
    return String(fields[field][0]);
  }
  return String(json?.error?.message || '');
}
