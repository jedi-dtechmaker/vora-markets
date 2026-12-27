import 'dotenv/config'
import { spawn } from 'node:child_process'

const port = Number(process.env.PORT || 3001)
const server = spawn('php', ['-d', 'upload_max_filesize=5M', '-d', 'post_max_size=6M', '-S', `0.0.0.0:${port}`, '-t', 'dist', 'scripts/php-router.php'], { stdio: 'inherit' })
server.on('error', error => { console.error(error.message); process.exitCode = 1 })
server.on('exit', code => { process.exitCode = code || 0 })
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => server.kill(signal))
