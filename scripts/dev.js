import { spawn } from 'node:child_process'
const children = [spawn(process.execPath, ['server/index.js'], { stdio: 'inherit' }), spawn('yarn', ['vite', '--host', '0.0.0.0'], { stdio: 'inherit' })]
let stopping = false
function stop(code = 0) { if (stopping) return; stopping = true; children.forEach(child => child.kill()); process.exitCode = code }
children.forEach(child => { child.on('error', error => { console.error(error.message); stop(1) }); child.on('exit', code => { if (!stopping) stop(code || 0) }) })
process.on('SIGINT', () => stop())
process.on('SIGTERM', () => stop())
