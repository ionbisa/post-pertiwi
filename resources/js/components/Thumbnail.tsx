import {flushSync} from 'react-dom';
import {useEffect, useRef, useState, type ImgHTMLAttributes, type ReactNode} from 'react';

// Limit both simultaneous transfers and new authenticated requests per tab.
const pending: Array<() => Promise<void>> = [];
const requests = new WeakMap<HTMLImageElement, Promise<void>>();
let active = 0;
let nextStart = 0;
let scheduled = false;

function pump() {
    if (scheduled || active >= 3 || !pending.length) return;
    scheduled = true;
    window.setTimeout(() => {
        scheduled = false;
        nextStart = performance.now() + 150;
        active++;
        pending.shift()!().finally(() => {
            active--;
            pump();
        });
        pump();
    }, Math.max(0, nextStart - performance.now()));
}

export function loadThumbnail(image: HTMLImageElement) {
    const existing = requests.get(image);
    if (existing) return existing;

    const request = new Promise<void>(resolve => {
        pending.push(async () => {
            if (image.isConnected && image.dataset.url) {
                // IntersectionObserver already checked visibility. Print also needs hidden rows.
                image.loading = 'eager';
                image.src = image.dataset.url;
                let timer = 0;
                try {
                    await Promise.race([
                        image.decode(),
                        new Promise((_, reject) => { timer = window.setTimeout(reject, 15000); }),
                    ]);
                } catch {
                    image.removeAttribute('src');
                    image.dispatchEvent(new Event('thumbnailerror'));
                } finally {
                    clearTimeout(timer);
                }
            }
            resolve();
        });
        pump();
    });
    requests.set(image, request);
    return request;
}

type Props = ImgHTMLAttributes<HTMLImageElement> & {url: string; fallback?: ReactNode};

export default function Thumbnail({url, fallback, ...props}: Props) {
    const ref = useRef<HTMLImageElement>(null);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const image = ref.current!;
        const fail = () => flushSync(() => setFailed(true));
        image.addEventListener('thumbnailerror', fail);
        const observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting)) {
                observer.disconnect();
                void loadThumbnail(image);
            }
        }, {rootMargin: '150px'});
        observer.observe(image);
        return () => {
            observer.disconnect();
            image.removeEventListener('thumbnailerror', fail);
        };
    }, [url]);
    return failed ? fallback ?? null : <img {...props} ref={ref} loading="lazy" data-url={url}/>;
}
