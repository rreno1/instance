const pesos = new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'});
export const formatMoney = (cents: number) => pesos.format(cents / 100);
