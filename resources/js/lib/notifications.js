const ALLOWED_TYPES = new Set(['success', 'error', 'warning', 'info']);

const listeners = new Set();

/**
 * Subscribe to imperative frontend notifications (`notify`, `notifySuccess`, `notifyError`).
 */
export function subscribeNotifications(listener) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

let clientCounter = 0;

/**
 * Push a live client-side notification directly into the top-right GSAP toast stack.
 */
export function notify(type, message) {
  const trimmed = typeof message === 'string' ? message.trim() : '';
  if (!trimmed) return null;

  const normalizedType = ALLOWED_TYPES.has(type) ? type : 'info';
  clientCounter += 1;
  const item = {
    id: `client-${Date.now()}-${clientCounter}`,
    type: normalizedType,
    message: trimmed,
    isFallback: false,
  };

  listeners.forEach((fn) => fn(item));
  return item;
}

export const notifySuccess = (message) => notify('success', message);
export const notifyError = (message) => notify('error', message);
export const notifyWarning = (message) => notify('warning', message);
export const notifyInfo = (message) => notify('info', message);

/**
 * Collect and deduplicate server-sent notifications across Inertia `notifications`, `flash`, and `errors`.
 */
export function extractServerNotifications(pageProps) {
  if (!pageProps || typeof pageProps !== 'object') {
    return [];
  }

  const result = [];
  const seen = new Set();

  const append = (type, message, id = null, isFallback = false) => {
    if (typeof message !== 'string') return;
    const trimmed = message.trim();
    if (!trimmed) return;

    const normalizedType = ALLOWED_TYPES.has(type) ? type : 'info';
    const signature = `${normalizedType}|${trimmed}`;
    if (seen.has(signature)) return;

    seen.add(signature);
    result.push({
      id: id || `fallback:${normalizedType}:${trimmed}`,
      type: normalizedType,
      message: trimmed,
      isFallback: isFallback && !id,
    });
  };

  if (Array.isArray(pageProps.notifications)) {
    pageProps.notifications.forEach((item, index) => {
      if (!item || typeof item !== 'object') return;
      append(
        item.type || 'info',
        item.message,
        item.id ? String(item.id) : `server-${index}`,
        false
      );
    });
  }

  const flash = pageProps.flash;
  if (flash && typeof flash === 'object') {
    ['success', 'error', 'warning', 'info'].forEach((tone) => {
      if (typeof flash[tone] === 'string' && flash[tone].trim() !== '') {
        append(tone, flash[tone], null, true);
      }
    });
  }

  const errors = pageProps.errors;
  if (errors && typeof errors === 'object') {
    Object.values(errors).forEach((entry) => {
      if (Array.isArray(entry)) {
        entry.forEach((msg) => append('error', msg, null, true));
      } else {
        append('error', entry, null, true);
      }
    });
  }

  return result;
}
