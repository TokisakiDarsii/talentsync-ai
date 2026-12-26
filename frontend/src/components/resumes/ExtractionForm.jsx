import { useState } from 'react'
import Button from '../ui/Button'
import Input from '../ui/Input'
import Textarea from '../ui/Textarea'
import TagInput from '../ui/TagInput'
import {
  blankEducation,
  blankExperience,
  cleanExtraction,
  emptyExtraction,
  validateExtraction,
} from '../../utils/resumes'

const educationFields = [
  { key: 'institution', label: 'Institution' },
  { key: 'degree', label: 'Degree' },
  { key: 'field', label: 'Field of study' },
  { key: 'year', label: 'Year' },
]

const experienceFields = [
  { key: 'title', label: 'Job title' },
  { key: 'company', label: 'Company' },
  { key: 'period', label: 'Period' },
  { key: 'description', label: 'Description', multiline: true },
]

function Repeater({ legend, items, onChange, blank, fields, addLabel }) {
  const update = (index, key, value) =>
    onChange(items.map((item, i) => (i === index ? { ...item, [key]: value } : item)))

  return (
    <fieldset className="space-y-3">
      <legend className="text-sm font-medium text-slate-700">{legend}</legend>
      {items.length === 0 && <p className="text-sm text-slate-500">Nothing listed.</p>}
      {items.map((item, index) => (
        <div key={index} className="space-y-3 rounded-lg border border-slate-200 p-3">
          <div className="grid gap-3 sm:grid-cols-2">
            {fields.map((f) =>
              f.multiline ? (
                <Textarea key={f.key} className="sm:col-span-2" label={f.label} rows={3}
                  value={item[f.key] ?? ''} onChange={(e) => update(index, f.key, e.target.value)} />
              ) : (
                <Input key={f.key} label={f.label} value={item[f.key] ?? ''}
                  onChange={(e) => update(index, f.key, e.target.value)} />
              ),
            )}
          </div>
          <Button variant="ghost" className="text-red-700 hover:bg-red-50"
            onClick={() => onChange(items.filter((_, i) => i !== index))}>
            Remove entry
          </Button>
        </div>
      ))}
      <Button variant="secondary" onClick={() => onChange([...items, blank()])}>{addLabel}</Button>
    </fieldset>
  )
}

export default function ExtractionForm({ initial, onSubmit, onCancel }) {
  const [values, setValues] = useState({ ...emptyExtraction(), ...initial })
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [busy, setBusy] = useState(false)

  const set = (field) => (e) => setValues((v) => ({ ...v, [field]: e.target.value }))
  const setList = (field) => (list) => setValues((v) => ({ ...v, [field]: list }))

  const submit = async (e) => {
    e.preventDefault()
    setFormError(null)
    const cleaned = cleanExtraction(values)
    const found = validateExtraction(cleaned)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      await onSubmit(cleaned)
    } catch (err) {
      const fieldErrors = Object.fromEntries(Object.entries(err.errors || {}).map(([k, v]) => [k, v[0]]))
      setErrors(fieldErrors)
      if (!Object.keys(fieldErrors).length) setFormError(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-6">
      {formError && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{formError}</p>}

      <div className="grid gap-4 sm:grid-cols-2">
        <Input label="Full name" value={values.full_name} onChange={set('full_name')} error={errors.full_name} />
        <Input label="Email" type="email" value={values.email} onChange={set('email')} error={errors.email} />
        <Input label="Phone" value={values.phone} onChange={set('phone')} error={errors.phone} />
        <Input label="Location" value={values.location} onChange={set('location')} error={errors.location} />
      </div>

      <Textarea label="Professional summary" rows={4} value={values.summary} onChange={set('summary')} error={errors.summary} />
      <TagInput label="Skills" value={values.skills} onChange={setList('skills')} />
      <Repeater legend="Education" items={values.education} onChange={setList('education')}
        blank={blankEducation} fields={educationFields} addLabel="Add education" />
      <Repeater legend="Work experience" items={values.experience} onChange={setList('experience')}
        blank={blankExperience} fields={experienceFields} addLabel="Add experience" />
      <TagInput label="Certifications" value={values.certifications} onChange={setList('certifications')} placeholder="Type a certification and press Enter" />
      <TagInput label="Keywords" value={values.keywords} onChange={setList('keywords')} placeholder="Type a keyword and press Enter" />

      <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
        <Button variant="secondary" onClick={onCancel} disabled={busy}>Cancel</Button>
        <Button type="submit" loading={busy}>Save and confirm</Button>
      </div>
    </form>
  )
}