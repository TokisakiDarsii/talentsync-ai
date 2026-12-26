import Button from './Button'
import Spinner from './Spinner'
import EmptyState from './EmptyState'

export default function DataTable({
  columns,
  rows,
  loading = false,
  emptyTitle = 'Nothing here yet',
  emptyDescription,
  page = 1,
  lastPage = 1,
  onPageChange,
  rowKey = 'id',
}) {
  if (loading) {
    return (
      <div className="grid place-items-center rounded-xl border border-slate-200 bg-surface p-12">
        <Spinner label="Loading data" />
      </div>
    )
  }

  if (!rows.length) return <EmptyState title={emptyTitle} description={emptyDescription} />

  return (
    <div className="rounded-xl border border-slate-200 bg-surface">
      <div className="overflow-x-auto">
        <table className="min-w-full divide-y divide-slate-200 text-sm">
          <thead className="bg-slate-50">
            <tr>
              {columns.map((c) => (
                <th key={c.key} scope="col" className="px-4 py-3 text-left font-semibold text-slate-600">{c.header}</th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((row) => (
              <tr key={row[rowKey]} className="transition-colors hover:bg-slate-50">
                {columns.map((c) => (
                  <td key={c.key} className="px-4 py-3 text-slate-700">{c.render ? c.render(row) : row[c.key]}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {onPageChange && lastPage > 1 && (
        <div className="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-sm text-slate-600">
          <span>Page {page} of {lastPage}</span>
          <div className="flex gap-2">
            <Button variant="secondary" disabled={page <= 1} onClick={() => onPageChange(page - 1)}>Previous</Button>
            <Button variant="secondary" disabled={page >= lastPage} onClick={() => onPageChange(page + 1)}>Next</Button>
          </div>
        </div>
      )}
    </div>
  )
}