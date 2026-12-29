import {useEffect, useState} from 'react';


export function usePagination<T>(items: T[], pageSize = 10) {
    const [page, setPage] = useState(1);
    const total = items.length;
    const pageCount = Math.max(1, Math.ceil(total / pageSize));
    const currentPage = Math.min(page, pageCount);
    const start = (currentPage - 1) * pageSize;
    const end = Math.min(start + pageSize, total);

    useEffect(() => {
        setPage(previous => Math.min(previous, pageCount));
    }, [pageCount]);

    return {
        rows: items.slice(start, end),
        pagination: {currentPage, pageCount, start, end, total, setPage},
    };
}

type Props = ReturnType<typeof usePagination>['pagination'] & {label: string; unit: string};

export default function TablePagination({currentPage, pageCount, start, end, total, setPage, label, unit}: Props) {
    if (pageCount <= 1) return null;

    return (
        <nav aria-label={label} className="d-flex d-print-none flex-column align-items-center gap-2 mt-3">
            <span className="small text-muted" aria-live="polite">
                {start + 1}–{end} dari {total} {unit}
            </span>
            <div className="d-flex align-items-center gap-2">
                <button type="button" className="btn btn-sm btn-outline-primary" disabled={currentPage === 1} onClick={() => setPage(currentPage - 1)}>
                    <i className="bi bi-chevron-left" aria-hidden="true"/> Previous
                </button>
                <span className="small text-nowrap">{currentPage} / {pageCount}</span>
                <button type="button" className="btn btn-sm btn-outline-primary" disabled={currentPage === pageCount} onClick={() => setPage(currentPage + 1)}>
                    Next <i className="bi bi-chevron-right" aria-hidden="true"/>
                </button>
            </div>
        </nav>
    );
}

// Keep form state and every printable row, even when the screen shows a single page.
export function useTablePages<T>(items: T[], label: string) {
    const {pagination} = usePagination(items);
    const rowClass = (index: number) =>
        index < pagination.start || index >= pagination.end ? 'off-page-row' : undefined;
    const controls = <TablePagination {...pagination} label={label} unit="baris"/>;
    return {rowClass, controls};
}
