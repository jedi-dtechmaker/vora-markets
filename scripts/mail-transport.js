import { lookup } from 'node:dns/promises'
import { isIP } from 'node:net'
import nodemailer from 'nodemailer'

export async function createVerificationTransport(env = process.env) {
  const { SMTP_HOST: host, SMTP_USER: user, SMTP_PASS: pass } = env
  if (!host || !user || !pass) throw new Error('SMTP is not configured')
  const port = Number(env.SMTP_PORT || 587)
  // Use the system resolver and keep the original hostname for TLS validation.
  const { address } = await lookup(host)
  return nodemailer.createTransport({
    host: address,
    port,
    secure: env.SMTP_SECURE ? env.SMTP_SECURE === 'true' : port === 465,
    requireTLS: port !== 465,
    tls: isIP(host) ? undefined : { servername: host },
    connectionTimeout: 10000,
    greetingTimeout: 10000,
    socketTimeout: 15000,
    auth: { user, pass },
  })
}
