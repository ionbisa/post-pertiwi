import {useState} from 'react';
import {money} from '../types';

type Totals = {net: number; sold: number; returns: number; returned: number};
type Month = Totals & {month: string};
export type Trend = {months: Month[]; date: string; previousThrough: string; previous: Totals};

const monthLabel = (month: string, short = false) =>
    new Date(month + '-01').toLocaleDateString('id-ID', {
        month: short ? 'short' : 'long', year: short ? '2-digit' : 'numeric', timeZone: 'UTC',
    });
const through = (date: string) => {
    const day = Number(date.slice(-2));
    return (day === 1 ? '1' : '1–' + day) + ' ' + monthLabel(date.slice(0, 7));
};
const compact = new Intl.NumberFormat('id-ID', {notation: 'compact', maximumFractionDigits: 1});
const percent = new Intl.NumberFormat('id-ID', {style: 'percent', maximumFractionDigits: 1});

export default function MonthlyTrend({trend}: {trend: Trend}) {
    const [metric, setMetric] = useState<'net' | 'sold'>('net');
    const [range, setRange] = useState(12);
    const [selected, setSelected] = useState('');
    const months = trend.months.slice(-range);
    const current = months[months.length - 1];
    const active = months.find(row => row.month === selected) ?? current;
    const running = active === current;
    const previous = trend.months[trend.months.indexOf(active) - 1];
    const base = running ? trend.previous[metric] : previous[metric];
    const delta = active[metric] - base;
    const values = months.map(row => row[metric]);
    const high = Math.max(0, ...values);
    const low = Math.min(0, ...values);
    const scale = high - low || 1;
    const zero = -low / scale * 100;
    const closed = months.slice(0, -1);
    const best = closed.reduce((a,b) => a[metric] >= b[metric] ? a : b);
    const format = (value: number) => metric === 'net' ? money(value) : value.toLocaleString('id-ID') + ' pcs';
    const direction = delta > 0 ? 'Naik' : delta < 0 ? 'Turun' : 'Tetap';
    const ratio = base > 0 ? Math.abs(delta) / base : 0;
    const change = ratio > 0 ? (ratio < 0.0005 ? ' <0,1%' : ' ' + percent.format(ratio)) : '';

    return <section className="panel monthly-trend mb-4" aria-label="Tren penjualan bulanan">
        <div className="trend-header">
            <div>
                <h2>Tren penjualan bulanan</h2>
                <small>{monthLabel(months[0].month)} – {monthLabel(current.month)} · Pilih batang untuk melihat rincian</small>
            </div>
            <div className="d-flex gap-2 flex-wrap">
                <div className="trend-toggle" role="group" aria-label="Metrik grafik">
                    <button aria-pressed={metric === 'net'} onClick={() => setMetric('net')}>Omzet bersih</button>
                    <button aria-pressed={metric === 'sold'} onClick={() => setMetric('sold')}>Barang terjual</button>
                </div>
                <select aria-label="Rentang grafik" className="form-select form-select-sm w-auto" value={range}
                    onChange={e => {setRange(Number(e.target.value)); setSelected('');}}>
                    <option value="6">6 bulan</option><option value="12">12 bulan</option>
                </select>
            </div>
        </div>
        <div className="trend-body">
            <div className="trend-chart">
                <div className="trend-plot" data-range={range}>
                    {[0, 1, 2, 3, 4].map(tick => <div key={tick} className="trend-line" style={{bottom: tick * 25 + '%'}}>
                        <span>{(high !== low || tick === 0) && compact.format(low + (high - low) * tick / 4)}</span>
                    </div>)}
                    <div className="trend-zero" style={{bottom: zero + '%'}}/>
                    {months.map(row => {
                        const value = row[metric];
                        const label = monthLabel(row.month) + ' · ' + format(value);
                        return <button key={row.month} aria-pressed={row === active} aria-label={label} title={label}
                            onClick={() => setSelected(row.month)}>
                            <span className="trend-bar" style={{opacity: value === 0 ? .4 : 1, bottom: (value < 0 ? zero + value / scale * 100 : zero) + '%',
                                height: Math.abs(value) / scale * 100 + '%'}}/>
                            <span className="trend-month">{monthLabel(row.month, true).split(" ").map(part => <span key={part}>{part}</span>)}</span>
                        </button>;
                    })}
                </div>
                <div className="trend-caption">
                    <span>{metric === 'net' ? 'Rupiah setelah retur penjualan' : 'Jumlah pcs sebelum retur'}</span>
                    <span><i className="bi bi-circle-fill me-1"/>Bulan dipilih</span>
                </div>
            </div>
            <aside aria-live="polite">
                <small>{running ? through(trend.date) : monthLabel(active.month)}</small>
                <strong>{format(active[metric])}</strong>
                <div className={delta > 0 ? 'trend-up' : delta < 0 ? 'trend-down' : ''}>
                    {direction}{change}{delta !== 0 && ' · ' + format(Math.abs(delta))}
                </div>
                <small>Dibanding {running ? through(trend.previousThrough) : monthLabel(previous.month)}</small>
                <b>{format(base)}</b>
                <hr/>
                <div className="d-flex justify-content-between gap-2"><span>Retur</span><b>{metric === 'net' ? money(active.returns) : active.returned + ' pcs'}</b></div>
                {best[metric] > 0 && <div className="mt-3"><small>Tertinggi dari bulan yang sudah selesai</small>
                    <b>{monthLabel(best.month)} · {format(best[metric])}</b></div>}
            </aside>
        </div>
    </section>;
}
