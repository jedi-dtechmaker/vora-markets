import './StoreThemeControls.css'

export const defaultStoreTheme = { fontFamily: 'modern', primaryColor: '#087957', backgroundColor: '#f8faf7' }
const fonts = {
  modern: { label: 'Modern', family: 'Arial, Helvetica, sans-serif' },
  classic: { label: 'Classic', family: 'Georgia, serif' },
  friendly: { label: 'Friendly', family: 'Trebuchet MS, sans-serif' },
}
function validColor(value, fallback) { return /^#[0-9a-f]{6}$/i.test(value || '') ? value : fallback }
export function storeTheme(theme = {}) {
  const font = fonts[theme.fontFamily] || fonts.modern
  const primary = validColor(theme.primaryColor, defaultStoreTheme.primaryColor)
  const background = validColor(theme.backgroundColor, defaultStoreTheme.backgroundColor)
  const ink = color => {
    const channels = [1, 3, 5].map(i => parseInt(color.slice(i, i + 2), 16) / 255).map(c => c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)
    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2] > 0.179 ? '#10251f' : '#ffffff'
  }
  return { '--store-font': font.family, '--store-primary': primary, '--store-primary-ink': ink(primary), '--store-background': background, '--store-background-ink': ink(background) }
}
export default function StoreThemeControls({ value, onChange }) {
  const theme = { ...defaultStoreTheme, ...value }
  return <div className="store-theme-controls">
    <div className="store-theme-heading"><strong>Store style</strong><span>Choose a font and colors for your storefront.</span></div>
    <label className="store-theme-field">Font<select value={theme.fontFamily} onChange={event => onChange('fontFamily', event.target.value)}>{Object.entries(fonts).map(([key, font]) => <option key={key} value={key}>{font.label}</option>)}</select></label>
    <div className="store-theme-colors"><label className="store-theme-color">Primary color<input type="color" value={theme.primaryColor} onChange={event => onChange('primaryColor', event.target.value)}/></label><label className="store-theme-color">Background color<input type="color" value={theme.backgroundColor} onChange={event => onChange('backgroundColor', event.target.value)}/></label></div>
    <div className="store-theme-preview" style={storeTheme(theme)}><small>STORE PREVIEW</small><strong>Welcome to your store</strong><span>Find something you love.</span><span className="store-theme-preview-button">Shop now</span></div>
  </div>
}
