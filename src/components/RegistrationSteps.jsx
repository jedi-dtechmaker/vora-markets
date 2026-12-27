import { Check } from 'lucide-react'
import './RegistrationSteps.css'

export default function RegistrationSteps({ role, current }) {
  const steps = role === 'seller'
    ? [['account', 'Account'], ['verify', 'Verify'], ['store', 'Store setup']]
    : [['account', 'Account']]
  const currentIndex = steps.findIndex(([id]) => id === current)
  return <nav className="registration-steps" aria-label="Registration progress"><ol>{steps.map(([id, label], index) => <li key={id} className={index < currentIndex ? 'is-complete' : index === currentIndex ? 'is-current' : ''} aria-current={index === currentIndex ? 'step' : undefined}><span className="registration-step-circle" aria-hidden="true">{index < currentIndex ? <Check size={15} strokeWidth={3}/> : index + 1}</span><span className="registration-step-label"><small>Step {index + 1}</small><strong>{label}</strong></span></li>)}</ol></nav>
}
