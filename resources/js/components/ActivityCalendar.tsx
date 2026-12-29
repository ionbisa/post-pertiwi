const dayLabel = new Intl.DateTimeFormat('id-ID', {dateStyle: 'long', timeZone: 'UTC'});
export type Calendar = {date: string; today: string; updated: string; days: Record<string, number>};

type Props = {calendar: Calendar; choose: (date: string) => void; unit: string};

export default function ActivityCalendar({calendar, choose, unit}: Props) {
    const {date, today, days} = calendar;
    const selected = new Date(date);
    const year = selected.getUTCFullYear();
    const month = selected.getUTCMonth();
    const first = new Date(Date.UTC(year, month, 1));
    const count = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    const offset = (first.getUTCDay() + 6) % 7;
    const shift = (delta: number) => choose(new Date(Date.UTC(year, month + delta, 1)).toISOString().slice(0, 10));
    return (
        <div className="ledger-calendar">
            <div className="d-flex align-items-center justify-content-between mb-3">
                <button className="btn btn-light btn-sm" aria-label="Bulan sebelumnya" onClick={() => shift(-1)}><i className="bi bi-chevron-left"/></button>
                <strong>{first.toLocaleDateString('id-ID', {month:'long', year:'numeric', timeZone:'UTC'})}</strong>
                <button className="btn btn-light btn-sm" aria-label="Bulan berikutnya" onClick={() => shift(1)}><i className="bi bi-chevron-right"/></button>
            </div>
            <div className="ledger-grid">
                {['Sen','Sel','Rab','Kam','Jum','Sab','Min'].map(day => <small key={day}>{day}</small>)}
                {Array.from({length: count}, (_, i) => {
                    const key = date.slice(0, 8) + String(i + 1).padStart(2, '0');
                    const title = dayLabel.format(new Date(key)) + ' · ' + (days[key] || 0) + ' ' + unit;
                    return <button key={key} title={title} aria-label={title} aria-pressed={key === date}
                        aria-current={key === today ? 'date' : undefined} className={days[key] ? 'has-events' : ''}
                        style={i === 0 ? {gridColumnStart: offset + 1} : undefined} onClick={() => choose(key)}>{i + 1}</button>;
                })}
            </div>
            <div className="d-flex justify-content-between align-items-center mt-3">
                <small><span className="text-primary">●</span> Ada {unit}</small>
                <button className="btn btn-sm btn-outline-primary" onClick={() => choose(today)}>Hari ini</button>
            </div>
        </div>
    );
}
