import type {Product} from '../types';

export default function ProductPhoto({product}: {product: Product}) {
    if (!product.photo_url) {
        return <span className="product-photo product-photo-empty" title="Belum ada foto">
            <i className="bi bi-image" aria-label="Belum ada foto" role="img"/>
        </span>;
    }

    const description = [product.name, product.color].filter(Boolean).join(' · ');
    return <a href={product.photo_url} target="_blank" rel="noreferrer"
        aria-label={`Lihat foto ${description} di tab baru`}>
        <img className="product-photo" src={product.photo_url} alt={description} loading="lazy" width={64} height={64}/>
    </a>;
}
