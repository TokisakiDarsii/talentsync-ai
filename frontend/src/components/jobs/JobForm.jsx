import { useState } from 'react'
import Input from '../ui/Input'
import Select from '../ui/Select'
import Textarea from '../ui/Textarea'
import TagInput from '../ui/TagInput'
import Button from '../ui/Button'
import { EDUCATION_LEVELS, EMPLOYMENT_TYPES, today, validateJob } from '../../utils/jobs'

const empty = {
  title: '',
  category_id: '',
  description: '',
  required_skills: [],
  preferred_skills: [],
  education_level: 'bachelor',
  min_experience_years: 0,
  employment_type: 'full_time',
  location: '',
  deadline: '',
  positions: 1,
}

const fromJob = (job) => ({
  title: job.title,
  category_id: String(job.category_id),
  description: job.description,
  required_skills: job.required_skills,
  preferred_skills: job.preferred_skills,
  education_level: job.education_level,
  min_experience_years: job.min_experience_years,
  employment_type: job.employment_type,
  location: job.location,
  deadline: job.deadline,
  positions: job.positions,
})

export default function JobForm({ job, categories, onSubmit, onCancel, submitLabel = 'Save job' }) {
  const [values, setValues] = useState(job ? fromJob(job) : empty)
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [busy, setBusy] = useState(false)

  const set = (field) => (e) => setValues((v) => ({ ...v, [field]: e.target.value }))
  const setList = (field) => (list) => setValues((v) => ({ ...v, [field]: list }))

  const submit = async (e) => {
    e.preventDefault()
    setFormError(null)
    const found = validateJob(values)
    setErrors(found)
    if (Object.keys(found).length) return

    setBusy(true)
    try {
      await onSubmit({
        ...values,
        category_id: Number(values.category_id),
        min_experience_years: Number(values.min_experience_years),
        positions: Number(values.positions),
      })
    } catch (err) {
      const fieldErrors = Object.fromEntries(Object.entries(err.errors || {}).map(([k, v]) => [k, v[0]]))
      setErrors(fieldErrors)
      if (!Object.keys(fieldErrors).length) setFormError(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-5 rounded-xl border border-slate-200 bg-surface p-5 shadow-sm">
      {formError && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{formError}</p>}

      <Input label="Job title" value={values.title} onChange={set('title')} error={errors.title} />

      <div className="grid gap-4 sm:grid-cols-2">
        <Select label="Category" value={values.category_id} onChange={set('category_id')} error={errors.category_id}>
          <option value="">Select a category</option>
          {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </Select>
        <Select label="Employment type" value={values.employment_type} onChange={set('employment_type')} error={errors.employment_type}>
          {EMPLOYMENT_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
        </Select>
      </div>

      <Textarea label="Description" rows={6} value={values.description} onChange={set('description')} error={errors.description}
        hint="Describe responsibilities and what success looks like. Use job-related criteria only." />

      <TagInput label="Required skills" value={values.required_skills} onChange={setList('required_skills')} error={errors.required_skills} />
      <TagInput label="Preferred skills" value={values.preferred_skills} onChange={setList('preferred_skills')} error={errors.preferred_skills} />

      <div className="grid gap-4 sm:grid-cols-2">
        <Select label="Education requirement" value={values.education_level} onChange={set('education_level')} error={errors.education_level}>
          {EDUCATION_LEVELS.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}
        </Select>
        <Input label="Minimum experience (years)" type="number" min="0" max="50" value={values.min_experience_years}
          onChange={set('min_experience_years')} error={errors.min_experience_years} />
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <Input label="Location" value={values.location} onChange={set('location')} error={errors.location} hint='For example "Manila" or "Remote".' />
        <Input label="Open positions" type="number" min="1" value={values.positions} onChange={set('positions')} error={errors.positions} />
      </div>

      <Input label="Application deadline" type="date" min={today()} value={values.deadline} onChange={set('deadline')} error={errors.deadline} />

      <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
        <Button variant="secondary" onClick={onCancel} disabled={busy}>Cancel</Button>
        <Button type="submit" loading={busy}>{submitLabel}</Button>
      </div>
    </form>
  )
}