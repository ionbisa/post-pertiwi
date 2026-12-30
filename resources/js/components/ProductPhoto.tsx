import Thumbnail from './Thumbnail';
import type {Product} from '../types';

export default function ProductPhoto({product}: {product: Product}) {
    if (!product.thumbnail_url || !product.photo_url) {
        return <span className="product-photo product-photo-empty" title="Belum ada foto">
            <i className="bi bi-image" aria-label="Belum ada foto" role="img"/>
        </span>;
    }

    const description = [product.name, product.color].filter(Boolean).join(' · ');
    return <a href={product.photo_url} target="_blank" rel="noreferrer"
        aria-label={`Lihat foto ${description} di tab baru`}>
        <Thumbnail className="product-photo" key={product.thumbnail_url} url={product.thumbnail_url} alt={description} width={64} height={64}/>
    </a>;
}
