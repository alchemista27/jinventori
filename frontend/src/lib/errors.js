export const extractApiError = (error, fallback = 'Terjadi kesalahan.') => {
  const data = error?.response?.data
  const msg = data?.messages?.error ?? data?.messages ?? data?.error
  if (msg && typeof msg === 'object') {
    const first = Object.values(msg)[0]
    if (first) return String(first)
  }
  if (typeof msg === 'string' && msg.trim() !== '') return msg
  return fallback
}
