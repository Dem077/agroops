// Vercel's browser build must use the backup's public HTTPS backend configuration.
export function checkVercelConfig(env) {
  if (!env.VERCEL) return
  for (const name of ['VITE_APPWRITE_ENDPOINT', 'VITE_APPWRITE_PROJECT_ID', 'VITE_APPWRITE_DATABASE_ID', 'VITE_APPWRITE_COLLECTION_ID']) {
    if (!env[name]?.trim() || env[name].includes('replace-with')) throw new Error(`Configure ${name} in the Vercel project before building.`)
  }
  const endpoint = new URL(env.VITE_APPWRITE_ENDPOINT)
  if (endpoint.protocol !== 'https:' || endpoint.hostname === 'localhost' || /^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(endpoint.hostname) || endpoint.hostname === '[::1]') {
    throw new Error('The backup deployment needs a public HTTPS Appwrite endpoint reachable from staff browsers.')
  }
  if (!endpoint.pathname.replace(/\/$/, '').endsWith('/v1')) throw new Error('VITE_APPWRITE_ENDPOINT must end with /v1.')
  if (Object.keys(env).some((name) => /^VITE_.*(?:KEY|TOKEN|SECRET|PASSWORD)/i.test(name))) {
    throw new Error('Remove private keys, tokens, secrets, and passwords from VITE_ variables.')
  }
}
if (process.argv[1] && import.meta.url === new URL(process.argv[1], 'file://').href) checkVercelConfig(process.env)
