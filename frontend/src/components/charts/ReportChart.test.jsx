import { render, screen } from '@testing-library/react'
import ReportChart from './ReportChart'

describe('ReportChart', () => {
  it('shows a message instead of an empty chart', () => {
    render(
      <ReportChart
        kind="barh"
        x="label"
        series={[{ key: 'count', label: 'Applications' }]}
        data={[{ label: 'Submitted', count: 0 }]}
        label="Chart"
      />,
    )
    expect(screen.getByText('No data to chart yet.')).toBeInTheDocument()
  })

  it('treats no rows as no data', () => {
    render(<ReportChart kind="line" x="month" series={[{ key: 'applications', label: 'Applications' }]} data={[]} label="Chart" />)
    expect(screen.getByText('No data to chart yet.')).toBeInTheDocument()
  })
})