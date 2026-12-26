import { useEffect, useState } from 'react'
import { Download } from 'lucide-react'
import { exportReport, getReport } from '../api/dashboard'
import ReportChart from '../components/charts/ReportChart'
import Button from '../components/ui/Button'
import Card from '../components/ui/Card'
import DataTable from '../components/ui/DataTable'
import Select from '../components/ui/Select'
import Spinner from '../components/ui/Spinner'
import { useToast } from '../components/ui/Toast'
import { todayKey } from '../utils/calendar'
import { saveBlob } from '../utils/download'
import { MONTH_OPTIONS, REPORTS, formatCell } from '../utils/reports'

export default function Reports() {
  const toast = useToast()
  const [type, setType] = useState(REPORTS[0].type)
  const [months, setMonths] = useState(6)
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, report: null })
  const [exporting, setExporting] = useState(false)

  const meta = REPORTS.find((r) => r.type === type)
  const params = type === 'monthly-activity' ? { months } : {}

  useEffect(() => {
    let off = false
    setState({ loading: true, error: null, report: null })
    getReport(type, type === 'monthly-activity' ? { months } : {})
      .then((report) => { if (!off) setState({ loading: false, error: null, report }) })
      .catch((err) => { if (!off) setState({ loading: false, error: err.message, report: null }) })
    return () => { off = true }
  }, [type, months, reload])

  const exportCsv = async () => {
    setExporting(true)
    try {
      const blob = await exportReport(type, params)
      saveBlob(blob, `${type}-${todayKey()}.csv`)
      toast.success('CSV downloaded.')
    } catch (err) {
      toast.error(err.message)
    } finally {
      setExporting(false)
    }
  }

  const { report } = state
  const columns = report
    ? report.columns.map((c) => ({ key: c.key, header: c.label, render: (r) => formatCell(r[c.key], c.type) }))
    : []
  const rows = report ? report.rows.map((r, i) => ({ ...r, id: i })) : []

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">Reports</h1>

      <div className="flex flex-wrap items-end gap-3">
        <Select className="w-full sm:w-72" label="Report" value={type} onChange={(e) => setType(e.target.value)}>
          {REPORTS.map((r) => <option key={r.type} value={r.type}>{r.title}</option>)}
        </Select>
        {type === 'monthly-activity' && (
          <Select className="w-full sm:w-40" label="Period" value={months} onChange={(e) => setMonths(Number(e.target.value))}>
            {MONTH_OPTIONS.map((n) => <option key={n} value={n}>Last {n} months</option>)}
          </Select>
        )}
        <Button variant="secondary" loading={exporting} disabled={state.loading || !report || rows.length === 0} onClick={exportCsv}>
          <Download className="h-4 w-4" aria-hidden="true" />
          Download CSV
        </Button>
      </div>

      <p className="text-sm text-slate-600">{meta.description}</p>

      {state.loading && <div className="grid place-items-center p-12"><Spinner label="Loading report" /></div>}

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => setReload((n) => n + 1)}>Retry</Button>
        </div>
      )}

      {report && (
        <>
          <Card title={meta.title}>
            <ReportChart
              kind={meta.chart.kind}
              data={rows}
              x={meta.chart.x}
              series={meta.chart.series}
              label={`${meta.title} chart. The same figures are in the table below.`}
            />
          </Card>
          <DataTable columns={columns} rows={rows} emptyTitle="No data for this report yet" emptyDescription="It will fill in as applications, interviews and hires are recorded." />
        </>
      )}
    </div>
  )
}