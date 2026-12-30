export type Product={id:number;sku:string;category:string;supplier:string;name:string;color:string;size:string;selling_price:string;member_price:string;reseller_price:string;photo_url: string | null;thumbnail_url:string|null;warehouse_stock?:number|null};
export const customerTiers = {member: 'Member', reseller: 'Reseller', public: 'Umum'};
export type CustomerTier = keyof typeof customerTiers;
export const productPrice = (product: Product, tier: CustomerTier) =>
    product[tier === 'public' ? 'selling_price' : tier === 'member' ? 'member_price' : 'reseller_price'];
export type Member={id:number;name:string;phone:string|null;address:string|null;notes:string|null};
export type Item={id:number;product:Product;quantity:number;unit_price:string};
export type Doc={id:number;number:string;type:string;occurred_at:string;created_at?:string;channel:string|null;customer:string|null;member:Member|null;notes:string|null;items:Item[]};
export const money=(v:number|string)=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',maximumFractionDigits:0}).format(Number(v));
export const labels:Record<string,string>={quotation:'Surat penawaran',purchase_order:'Purchase Order (PO)',receipt:'Barang masuk',consignment:'Kirim titipan',retail_sale:'Penjualan ritel',buyout_sale:'Beli putus member',consignment_sale:'Penjualan titipan',sale_return:'Retur penjualan',consignment_return:'Pengembalian titipan',offline:'Offline',whatsapp:'WhatsApp',instagram:'Instagram',tiktok:'TikTok Shop',shopee:'Shopee',member:'Member / reseller',warehouse:'Gudang',quarantine:'Karantina'};
