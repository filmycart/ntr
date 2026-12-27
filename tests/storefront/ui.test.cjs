// Run with: node tests/storefront/ui.test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
class El {
  constructor() { this.events = {}; this.attrs = {}; this.children = []; this.value = ''; }
  addEventListener(n, f) { (this.events[n] ||= []).push(f); }
  emit(n, e = {}) { for (const f of this.events[n] || []) f(e); }
  setAttribute(n, v) { this.attrs[n] = v; }
  getAttribute(n) { return this.attrs[n] ?? null; }
  removeAttribute(n) { delete this.attrs[n]; }
  appendChild(e) { this.children.push(e); }
}
const dialog = new El(), pin = new El(), label = new El(), form = new El(), close = new El(), location = new El();
dialog.showModal = () => { dialog.open = true; };
dialog.close = () => { dialog.open = false; };
dialog.querySelector = () => close;
const root = new El(), slides = [new El(), new El(), new El()], dots = new El(), pause = new El(), prev = new El(), next = new El();
root.querySelectorAll = () => slides;
root.querySelector = s => ({'[data-nt-dots]':dots,'[data-nt-pause]':pause,'[data-nt-prev]':prev,'[data-nt-next]':next})[s];
const image = new El(), thumb = new El(); thumb.setAttribute('data-nt-image','photo.png');
const variantForm = new El(), variant = new El(), qty = new El();
variant.options = [new El(), new El()]; variant.options[1].setAttribute('data-stock','4');
variant.selectedIndex = 0; qty.value = '8';
variantForm.querySelector = s => s === '[data-nt-variant]' ? variant : qty;
const document = new El();
document.getElementById = id => ({'nt-location-dialog':dialog,'nt-pin':pin,'nt-location-form':form,'nt-main-image':image})[id];
document.querySelector = s => s === '[data-nt-pin-label]' ? label : null;
document.querySelectorAll = s => ({
  '[data-nt-location]':[location], '.nt-category-menu':[], '[data-nt-carousel]':[root],
  '[data-nt-image]':[thumb], '[data-nt-variant-form]':[variantForm]
})[s] || [];
document.createElement = () => new El();
const media = new El(); media.matches = false;
const window = { matchMedia: () => media };
const storage = new Map();
const localStorage = {getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)};
const timers = new Map(); let id = 0;
const setTimeout = fn => { timers.set(++id,fn); return id; };
const clearTimeout = key => timers.delete(key);
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../js/nt-storefront.js'),'utf8'),
  {document,window,localStorage,setTimeout,clearTimeout,Array});
location.emit('click'); assert.equal(dialog.open,true);
pin.value = '560001'; form.emit('submit',{preventDefault(){}});
assert.equal(dialog.open,false); assert.equal(storage.get('nt_delivery_pin'),'560001');
assert.equal(label.textContent,'PIN 560001');
next.emit('click'); assert.equal(slides[1].hidden,false); assert.equal(slides[0].hidden,true);
prev.emit('click'); assert.equal(slides[0].hidden,false);
dots.children[2].emit('click'); assert.equal(slides[2].hidden,false);
pause.emit('click'); assert.equal(pause.getAttribute('aria-label'),'Play promotions');
thumb.emit('click'); assert.equal(image.src,'photo.png');
variant.selectedIndex = 1; variant.emit('change'); assert.equal(qty.max,'4'); assert.equal(qty.value,'4');
console.log('Storefront interaction tests passed.');
