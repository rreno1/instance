<script<?= $nonceAttr ?>>
const cartStorageKey = 'tabo.checkout-cart.v1';
const cart = new Map();
let shops = [];
let shopId = null;
const chosenShop = () => shops.find((shop) => String(shop.id) === shopId);
function notify(message) {
  const status = document.querySelector('#cart-message');
  status.textContent = message;
  status.hidden = !message;
}
function saveCart() {
  try {
    if (!cart.size) { sessionStorage.removeItem(cartStorageKey); return true; }
    sessionStorage.setItem(cartStorageKey, JSON.stringify({
      shopId, items: [...cart].map(([id, line]) => ({ id, quantity: line.quantity })),
    }));
    return true;
  } catch { return false; }
}
function restoreCart() {
  cart.clear();
  shopId = null;
  try {
    const saved = JSON.parse(sessionStorage.getItem(cartStorageKey));
    if (!saved || typeof saved.shopId !== 'string' || !Array.isArray(saved.items)) return;
    const shop = shops.find((entry) => String(entry.id) === saved.shopId);
    if (!shop) { sessionStorage.removeItem(cartStorageKey); notify('Your saved shop is no longer available.'); return; }
    let unavailable = false;
    for (const line of saved.items.slice(0, 25)) {
      const item = shop.items.find((entry) => String(entry.id) === line?.id);
      if (!item || !Number.isInteger(line.quantity) || line.quantity < 1 || line.quantity > 25) {
        unavailable = true;
        continue;
      }
      cart.set(line.id, { name: item.name, quantity: line.quantity, price: Number(item.price_cents) });
    }
    shopId = cart.size ? saved.shopId : null;
    saveCart();
    if (unavailable) notify('Some saved items are no longer available. Review the updated cart before ordering.');
  } catch {
    // Treat malformed or unavailable storage as an empty cart.
  }
}
const cartQuantity = () => [...cart.values()].reduce((sum, line) => sum + line.quantity, 0);
const cartSubtotal = () => [...cart.values()].reduce((sum, line) => sum + line.price * line.quantity, 0);
function showCartCount() {
  const qty = cartQuantity();
  const navCount = document.querySelector('#nav-cart-count');
  if (navCount) navCount.textContent = qty ? ' (' + qty + ')' : '';
  document.querySelector('#cart-count').textContent = qty + (qty === 1 ? ' item' : ' items');
}
async function loadCartCatalog() {
  const response = await fetch('/api/v1/catalog', {headers: {Accept: 'application/json'}});
  if (!response.ok) throw new Error('Catalog unavailable.');
  const result = await response.json();
  if (!Array.isArray(result.shops)) throw new Error('Catalog unavailable.');
  shops = result.shops;
  restoreCart();
}
</script>
