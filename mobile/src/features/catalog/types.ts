export type Product = {id:number;shop_id:number;name:string;description:string|null;price_cents:number};
export type Shop = {id:number;name:string;description:string|null;offers_pickup:boolean;offers_delivery:boolean;delivery_fee_cents:number;profile_image_url:string|null;cover_image_url:string|null;supports_wallet:boolean;items:Product[]};
export type CatalogPage = {shops:Shop[];next_after:number|null};
