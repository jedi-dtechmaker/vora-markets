import Hero from '../components/Hero'
import Features from '../components/Features'
import PlatformOverview from '../components/PlatformOverview'
import EarlyAccess from '../components/EarlyAccess'
import FAQ from '../components/FAQ'
import { useSite } from '../contexts/SiteContext'
export default function Home() { const { waitlistEnabled } = useSite(); return <main><Hero/><Features/><PlatformOverview/>{waitlistEnabled && <EarlyAccess/>}<FAQ/></main> }
