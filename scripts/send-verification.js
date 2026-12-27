// Local SMTP transport for the branded transactional messages built by PHP.
import 'dotenv/config'
import { fileURLToPath } from 'node:url'
import { createVerificationTransport } from './mail-transport.js'

let input = ''
for await (const chunk of process.stdin) {
  input += chunk
  if (input.length > 65536) process.exit(1)
}
try {
  const { email, subject, text, html } = JSON.parse(input)
  if (typeof email !== 'string' || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || typeof subject !== 'string' || /[\r\n]/.test(subject) || typeof text !== 'string' || typeof html !== 'string') throw new Error('Invalid message')
  const transport = await createVerificationTransport()
  await transport.sendMail({ from: process.env.SMTP_FROM || { name: 'VoraMarket', address: process.env.SMTP_USER }, to: email, subject, text, html, attachments: [{ filename: 'vora-logo.png', path: fileURLToPath(new URL('../public/images/vora-email-logo.png', import.meta.url)), cid: 'vora-logo' }] })
} catch (error) {
  console.error('Email delivery failed:', error.message)
  process.exitCode = 1
}
