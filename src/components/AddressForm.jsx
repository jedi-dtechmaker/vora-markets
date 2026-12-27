export default function AddressForm({ address, onSave, onCancel, busy }) {
  const fields = [
    ['recipient', 'Recipient name', 150], ['phone', 'Phone number', 40],
    ['address_line', 'Street address', 255], ['city', 'City', 100],
    ['region', 'State / region', 100], ['country', 'Country', 100],
  ]
  return <form className="commerce-fields" onSubmit={event => { event.preventDefault(); onSave({ ...Object.fromEntries(new FormData(event.currentTarget)), id: address?.id }) }}>
    {fields.map(([name, label, maxLength]) => <label key={name}>{label}<input name={name} defaultValue={address?.[name] || (name === 'country' ? 'Nigeria' : '')} maxLength={maxLength} autoComplete={name === 'phone' ? 'tel' : 'off'} required/></label>)}
    <div className="commerce-form-actions"><button className="button button-dark" disabled={busy}>{busy ? 'Saving…' : 'Save address'}</button>{onCancel && <button type="button" className="workspace-outline" onClick={onCancel}>Cancel</button>}</div>
  </form>
}
