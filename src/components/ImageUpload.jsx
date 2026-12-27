import { useEffect, useRef, useState } from 'react'
import { ImagePlus, Trash2 } from 'lucide-react'
import './ImageUpload.css'

export default function ImageUpload({ label, value, onChange, onUploadingChange, hint }) {
  const [uploading, setUploading] = useState(false)
  const [error, setError] = useState('')
  const [broken, setBroken] = useState(false)
  const controller = useRef(null)
  const onUploadingChangeRef = useRef(onUploadingChange)
  onUploadingChangeRef.current = onUploadingChange
  useEffect(() => () => { controller.current?.abort(); onUploadingChangeRef.current?.(false) }, [])
  useEffect(() => setBroken(false), [value])
  async function selectImage(event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    setError('')
    if (file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { setError('Choose a JPG, PNG or WebP image.'); return }
    if (file.size > 5 * 1024 * 1024) { setError('Choose an image no larger than 5 MB.'); return }
    const data = new FormData()
    data.append('image', file)
    controller.current = new AbortController()
    setUploading(true); onUploadingChangeRef.current?.(true)
    try {
      const response = await fetch('/api/media', { method: 'POST', body: data, signal: controller.current.signal })
      const result = await response.json().catch(() => ({}))
      if (!response.ok || !result.url) throw new Error(result.error || 'Image upload failed. Please try again.')
      onChange(result.url)
    } catch (err) { if (err.name !== 'AbortError') setError(err.message || 'Image upload failed. Please try again.') }
    finally { if (!controller.current?.signal.aborted) { setUploading(false); onUploadingChangeRef.current?.(false) } }
  }
  return <div className="image-upload">
    <span className="image-upload-label">{label}</span>
    {value && <div className="image-upload-preview">{!broken ? <img src={value} alt="Selected image preview" onError={() => setBroken(true)}/> : <span>Preview unavailable</span>}<button type="button" onClick={() => onChange('')} disabled={uploading} aria-label={`Remove ${label.toLowerCase()}`}><Trash2 size={16}/></button></div>}
    <label className={`image-upload-picker${uploading ? ' is-uploading' : ''}`}><ImagePlus size={19} aria-hidden="true"/><span>{uploading ? 'Uploading…' : value ? 'Change image' : 'Upload image'}</span><input type="file" accept="image/jpeg,image/png,image/webp" disabled={uploading} onChange={selectImage}/></label>
    <small>{hint || 'JPG, PNG or WebP, up to 5 MB.'}</small>
    <details><summary>Or use an image link</summary><label className="image-upload-url">Image URL<input type="text" maxLength={2048} value={value || ''} onChange={event => onChange(event.target.value)} placeholder="https://example.com/image.jpg" disabled={uploading}/></label></details>
    {error && <p className="image-upload-error" role="alert">{error}</p>}
  </div>
}
