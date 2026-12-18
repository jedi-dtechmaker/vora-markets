import { Route, Routes } from 'react-router-dom'
import Navbar from './components/Navbar'
import Footer from './components/Footer'
import Home from './pages/Home'
import AnalyticsTracker from './components/AnalyticsTracker'
function InformationPage({ title }) { return <main className="info-page section-shell"><span className="eyebrow line-label">VORA MARKET</span><h1>{title}</h1><p>We’re getting everything ready for launch. This information will be available soon.</p><p>For questions, please contact <a href="mailto:hello@voramarket.com">hello@voramarket.com</a>.</p><a className="text-link" href="/">← Back to home</a></main> }
export default function App() { return <><AnalyticsTracker/><Navbar/><Routes><Route path="/" element={<Home/>}/><Route path="/privacy" element={<InformationPage title="Privacy Policy"/>}/><Route path="/terms" element={<InformationPage title="Terms of Service"/>}/></Routes><Footer/></> }
