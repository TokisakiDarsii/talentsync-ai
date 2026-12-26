import { useState } from 'react'
import Button from '../ui/Button'
import Input from '../ui/Input'
import Select from '../ui/Select'
import Textarea from '../ui/Textarea'
import { todayKey } from '../../utils/calendar'
import { INTERVIEW_TYPES, joinDateTime, splitDateTime, validateInterview } from '../../utils/interviews'

export default function InterviewForm({
  applications = [],
  initial,
  defaultDate,
  submitLabel = 'Schedule interview',
  onSubmit,
  onCancel,
}) {
  const editing = Boolean(initial)
  const [values, setValues] = useState(() => {
    if (initial) {
      const s = splitDateTime(initial.start)
      const e = splitDateTime(initial.end)
      return {
        application_id: String(initial.application_id),
        date: s.date,
        start_time: s.time,
        end_time: e.time,
        type: initial.type,
        instructions: initial.instructions ?? '',
      }
    }
    return {
      application_id: '',
      date: defaultDate && defaultDate >= todayKey() ? defaultDate : '',
      start_time: '',
      end_time: '',
      type: 'video',
      instructions: '',
    }
  })
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [busy, setBusy] = useState(false)

  const set = (field) => (e) => setValues((v) => ({ ...v, [field]: e.target.value }))

  const submit = async (e) => {
    e.preventDefault()
    setFormError(null)
    const found = validateInterview(values, { requireApplication: !editing })
    setErrors(found)
    if (Object.keys(found).length) return

    setBusy(true)
    try {
      await onSubmit({
        ...(editing ? {} : { application_id: Number(values.application_id) }),
        start: joinDateTime(values.date, values.start_time),
        end: joinDateTime(values.date, values.end_time),
        type: values.type,
        instructions: values.instructions.trim(),
      })
    } catch (err) {
      const s = err.errors || {}
      const mapped = {
        application_id: s.application_id?.[0],
        date: s.start?.[0],
        end_time: s.end?.[0],
        type: s.type?.[0],
        instructions: s.instructions?.[0],
      }
      setErrors(mapped)
      if (!Object.values(mapped).some(Boolean)) setFormError(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      {formError && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{formError}</p>}

      {editing ? (
        <div className="text-sm">
          <p className="text-xs text-slate-500">Applicant</p>
          <p className="mt-0.5 font-medium text-slate-900">{initial.applicant?.name} - {initial.job.title}</p>
        </div>
      ) : (
        <Select label="Applicant" value={values.application_id} onChange={set('application_id')} error={errors.application_id}>
          <option value="">Select an applicant</option>
          {applications.map((a) => (
            <option key={a.id} value={a.id}>{a.applicant.name} - {a.job.title}</option>
          ))}
        </Select>
      )}

      <Input label="Date" type="date" min={todayKey()} value={values.date} onChange={set('date')} error={errors.date} />

      <div className="grid gap-4 sm:grid-cols-2">
        <Input label="Start time" type="time" value={values.start_time} onChange={set('start_time')} error={errors.start_time} />
        <Input label="End time" type="time" value={values.end_time} onChange={set('end_time')} error={errors.end_time} />
      </div>

      <Select label="Interview type" value={values.type} onChange={set('type')} error={errors.type}>
        {INTERVIEW_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
      </Select>

      <Textarea
        label="Meeting instructions (optional)"
        rows={3}
        maxLength={1000}
        value={values.instructions}
        onChange={set('instructions')}
        error={errors.instructions}
        hint="Visible to the applicant. For example a meeting link, address or what to prepare."
      />

      <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
        <Button variant="secondary" onClick={onCancel} disabled={busy}>Cancel</Button>
        <Button type="submit" loading={busy}>{submitLabel}</Button>
      </div>
    </form>
  )
}