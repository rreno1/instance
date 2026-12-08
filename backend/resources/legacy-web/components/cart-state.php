<script<?= $nonceAttr ?>>
const cartStorageKey = 'tabo.checkout-cart.v1';
const cart = new Map();
let shops = [];
let shopId = null;
let cartShop = null;
let cartReady = false;
const chosenShop = () => cartShop;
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
async function restoreCart() {
  let saved;
  try { saved = JSON.parse(sessionStorage.getItem(cartStorageKey)); }
  catch { saved = null; }
  if (!saved || !/^\d+$/.test(String(saved.shopId)) || !Array.isArray(saved.items)) {
    cart.clear(); shopId = null; cartShop = null;
    return;
  }
  const entries = [...new Map(saved.items.slice(0, 25)
    .filter((line) => /^\d+$/.test(String(line?.id)) && Number.isInteger(line?.quantity)
      && line.quantity > 0 && line.quantity <= 25)
    .map((line) => [String(line.id), line.quantity]))];
  const shopParam = String(saved.shopId);
  if (!entries.length) { cart.clear(); shopId = null; cartShop = null; saveCart(); return; }
  const params = new URLSearchParams({shop_id: shopParam});
  entries.forEach(([id]) => params.append('items[]', id));
  const response = await fetch('/api/v1/catalog/cart?' + params, {headers: {Accept: 'application/json'}});
  if (!response.ok) throw new Error('Could not refresh the cart.');
  const result = await response.json();
  if (!Array.isArray(result.shops)) throw new Error('Could not refresh the cart.');
  const shop = result.shops.find((entry) => String(entry.id) === shopParam);
  const itemMap = new Map((shop?.items ?? []).map((entry) => [String(entry.id), entry]));
  cart.clear();
  for (const [id, quantity] of entries) {
    const item = itemMap.get(id);
    if (item) cart.set(id, {name: item.name, quantity, price: Number(item.price_cents)});
  }
  cartShop = cart.size ? shop : null;
  shopId = cart.size ? shopParam : null;
  saveCart();
  if (!shop) notify('Your saved shop or items are no longer available.');
  else if (cart.size !== entries.length) notify('Some saved items are no longer available. Review the updated cart before ordering.');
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
  cartReady = false;
  await restoreCart();
  cartReady = true;
}
</script>
