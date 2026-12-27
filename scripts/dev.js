import 'dotenv/config'
import { spawn, spawnSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import { resolve } from 'node:path'

const port = Number(process.env.PORT || 3001)
const localDir = resolve('.local')
const localConfig = resolve(localDir, 'config.php')
const socket = resolve(localDir, 'mysql.sock')
const children = []
let localDatabase = null
let databaseMonitor
let stopping = false
function stop(code = 0) {
  if (stopping) return
  stopping = true
  clearInterval(databaseMonitor)
  if (localDatabase) localDatabase.kill()
  children.forEach(child => child.kill())
  process.exitCode = code
}
function run(command, args, options = {}) {
  const child = spawn(command, args, { stdio: 'inherit', ...options })
  children.push(child)
  child.on('error', error => { console.error(`${command}: ${error.message}`); stop(1) })
  child.on('exit', code => { if (!stopping) { console.error(`${command} stopped.`); stop(code || 1) } })
  return child
}
function databaseReady() {
  return spawnSync('mysqladmin', [`--socket=${socket}`, 'ping'], { stdio: 'ignore', timeout: 3000 }).status === 0
}
function ensureDatabase() {
  if (stopping || localDatabase || databaseReady()) return
  console.log('Starting the project’s local database…')
  const child = spawn('mariadbd', [`--datadir=${resolve(localDir, 'mysql')}`, `--socket=${socket}`, `--pid-file=${resolve(localDir, 'mysql.pid')}`, '--skip-networking', `--log-error=${resolve(localDir, 'mysql.log')}`], { stdio: 'inherit' })
  localDatabase = child
  child.on('error', error => { console.error(`Local database: ${error.message}`) })
  child.on('close', () => {
    if (localDatabase === child) localDatabase = null
    if (!stopping) console.error('Local database stopped. Check .local/mysql.log; the dev server will retry.')
  })
}
if (existsSync(localConfig)) {
  ensureDatabase()
  for (let attempts = 0; attempts < 50 && !databaseReady() && !stopping; attempts++) await new Promise(resolveWait => setTimeout(resolveWait, 200))
  if (!databaseReady()) { console.error('Local database could not start. Check .local/mysql.log.'); stop(1) }
  if (!stopping) {
    console.log('Using the project’s local database.')
    const migration = spawnSync('php', ['scripts/migrate-local-chat.php'], { env: { ...process.env, VORA_LOCAL_DB_CONFIG: localConfig }, stdio: 'inherit' })
    if (migration.status !== 0) console.error('Chat tables could not be prepared. Apply database/20261225_chat.sql to the local database.')
    const orderMigration = spawnSync('php', ['scripts/migrate-local-orders.php'], { env: { ...process.env, VORA_LOCAL_DB_CONFIG: localConfig }, stdio: 'inherit' })
    if (orderMigration.status !== 0) console.error('Order tables could not be prepared. Apply database/20261225_order_management.sql to the local database.')
    const paymentMigration = spawnSync('php', ['scripts/migrate-local-payments.php'], { env: { ...process.env, VORA_LOCAL_DB_CONFIG: localConfig }, stdio: 'inherit' })
    if (paymentMigration.status !== 0) console.error('Payment tables could not be prepared. Apply database/20261225_monnify_payments.sql to the local database.')
    // The database may have been started independently. Restore it if it later stops.
    databaseMonitor = setInterval(ensureDatabase, 5000)
  }
}
if (!stopping) {
  const mailEnv = process.env.SMTP_HOST && process.env.SMTP_USER && process.env.SMTP_PASS ? { VORA_VERIFICATION_SMTP: '1' } : { VORA_VERIFICATION_MAIL_LOG: resolve(localDir, 'verification-mail.log') }
  const phpEnv = existsSync(localConfig) ? { ...process.env, VORA_LOCAL_DB_CONFIG: localConfig, ...mailEnv } : process.env
  run('php', ['-d', 'upload_max_filesize=5M', '-d', 'post_max_size=6M', '-S', `127.0.0.1:${port}`, '-t', 'public', 'scripts/php-router.php'], { env: phpEnv })
  run('yarn', ['vite', '--host', '0.0.0.0'])
}
process.on('SIGINT', () => stop())
process.on('SIGTERM', () => stop())
