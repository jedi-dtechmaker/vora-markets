import 'dotenv/config'
import http from 'node:http'
import { readFile, stat } from 'node:fs/promises'
import { extname, resolve, sep } from 'node:path'
import nodemailer from 'nodemailer'

const port = Number(process.env.PORT || 3001)
const dist = resolve('dist')
const attempts = new Map()
const categories = new Set(['Business owner', 'Online seller', 'Supplier or vendor', 'Shopper', 'Developer', 'Other'])
const mimeTypes = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8', '.png': 'image/png', '.svg': 'image/svg+xml', '.ico': 'image/x-icon', '.woff2': 'font/woff2' }
const clean = value => typeof value === 'string' ? value.trim().replace(/[\r\n]+/g, ' ') : ''
const sendJson = (res, status, body) => { res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' }); res.end(JSON.stringify(body)) }

async function handleWaitlist(req, res) {
  const now = Date.now()
  // Memory-based rate limit for a single server instance.
  const key = req.socket.remoteAddress
  const recent = (attempts.get(key) || []).filter(time => now - time < 15 * 60 * 1000)
  if (recent.length >= 10) return sendJson(res, 429, { error: 'Too many attempts. Please try again later.' })
  recent.push(now); attempts.set(key, recent)
  for (const [address, times] of attempts) if (now - times[times.length - 1] >= 15 * 60 * 1000) attempts.delete(address)

  let body = ''
  try {
    for await (const chunk of req) {
      body += chunk
      if (Buffer.byteLength(body) > 8192) return sendJson(res, 413, { error: 'Request is too large.' })
    }
    const input = JSON.parse(body)
    const details = { full_name: clean(input.full_name), email: clean(input.email), category: clean(input.category), country: clean(input.country), business_name: clean(input.business_name) }
    if (!details.full_name || details.full_name.length > 150 || details.email.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(details.email) || !categories.has(details.category) || !details.country || details.country.length > 100 || details.business_name.length > 150) return sendJson(res, 400, { error: 'Please check your details and try again.' })

    const { SMTP_HOST, SMTP_USER, SMTP_PASS } = process.env
    const recipient = process.env.WAITLIST_TO || SMTP_USER
    const from = process.env.SMTP_FROM || SMTP_USER
    if (!SMTP_HOST || !SMTP_USER || !SMTP_PASS || !recipient || !from) return sendJson(res, 503, { error: 'Waitlist signup is not available just yet. Please check back soon.' })
    const smtpPort = Number(process.env.SMTP_PORT || 587)
    const transport = nodemailer.createTransport({ host: SMTP_HOST, port: smtpPort, secure: process.env.SMTP_SECURE ? process.env.SMTP_SECURE === 'true' : smtpPort === 465, auth: { user: SMTP_USER, pass: SMTP_PASS } })
    await transport.sendMail({ from, to: recipient, replyTo: details.email, subject: 'New Vora Market waitlist signup', text: `A new person joined the Vora Market waitlist.\n\nName: ${details.full_name}\nEmail: ${details.email}\nCategory: ${details.category}\nCountry: ${details.country}\nBusiness name: ${details.business_name || 'Not provided'}\n` })
    return sendJson(res, 200, { success: true })
  } catch (error) {
    if (error instanceof SyntaxError) return sendJson(res, 400, { error: 'Please check your details and try again.' })
    console.error('Waitlist email could not be sent:', error.message)
    return sendJson(res, 500, { error: 'We couldn’t complete your signup. Please try again.' })
  }
}

async function serveApp(req, res) {
  try {
    const pathname = decodeURIComponent(new URL(req.url, 'http://localhost').pathname)
    let file = resolve(dist, `.${pathname}`)
    if (file !== dist && !file.startsWith(dist + sep)) return sendJson(res, 403, { error: 'Forbidden' })
    try { if (!(await stat(file)).isFile()) file = resolve(dist, 'index.html') } catch { file = resolve(dist, 'index.html') }
    const content = await readFile(file)
    res.writeHead(200, { 'Content-Type': mimeTypes[extname(file)] || 'application/octet-stream' }); res.end(content)
  } catch { sendJson(res, 404, { error: 'Page not found. Build the frontend first with yarn build.' }) }
}

http.createServer((req, res) => {
  const pathname = new URL(req.url, 'http://localhost').pathname
  if (pathname === '/api/waitlist') {
    if (req.method !== 'POST') { res.setHeader('Allow', 'POST'); return sendJson(res, 405, { error: 'Method not allowed.' }) }
    return handleWaitlist(req, res)
  }
  if (req.method === 'GET' || req.method === 'HEAD') return serveApp(req, res)
  return sendJson(res, 404, { error: 'Not found.' })
}).listen(port, () => console.log(`Vora Market server running on http://localhost:${port}`))
