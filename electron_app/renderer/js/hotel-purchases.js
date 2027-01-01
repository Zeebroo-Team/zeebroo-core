'use strict';

// Hotel > Rooms & Rates > Services & Items > Buy items: what was bought for the hotel, a new purchase, and sending
// things back to the supplier. It is the GRN window of restaurant-outsource.js with hotel items in it. Every purchase
// is a GRN, so it is also in Inventory > Goods Receive. Without a supplier it is saved as paid.
// Server side: Modules/Hotel PurchaseApiController. Load after restaurant-outsource.js.
window.HotelPurchases = (() => {
  const view = name => { activateTab('hotel'); document.querySelector(`#hotel-rooms-view [data-htl-view="${name}"]`)?.click(); };
  const KIND = {
    icon: 'fa-cart-shopping', title: 'Items You Bought', newTitle: 'Buy Items', newButton: 'Buy items', saveButton: 'Save purchase', word: ['purchase', 'purchases'], itemKey: 'item_id',
    empty: ['Nothing bought yet', 'Click Buy items when new umbrellas, towels or drinks come to the hotel.'],
    noItems: { title: 'No item has a stock yet', text: 'Open an item in Services & Items and turn on Track stock. Then you can buy it here.', button: 'Open Services & Items',
      canOpen: () => true, open: () => view('extras') },
    ask: 'What did you buy?', searchLabel: 'Search hotel items', noMatch: 'No item with that name. Only items with Track stock on are here.',
    denied: 'You do not have permission to buy items. Ask the owner to change your role.',
    gone: 'Nothing of this purchase can be returned. The items are with guests, lost, removed or already returned.', returnNote: 'Use Remove in Stock for damaged items that do not go back.',
    expiry: false, whole: true, needSupplier: true,
    canBuy: () => hasFeature('hotel_management') && hasMemberPerm('hotel_rooms'),
    canPay: () => hasMemberPerm('inv_purchasing'), // the same right as Make Payment in Goods Receive
    api: { items: API.hotelPurchaseItems, list: API.hotelPurchases, save: API.hotelPurchase, returnable: API.hotelPurchaseReturnable, giveBack: API.hotelPurchaseReturn },
    refresh() { if (_activeTab() === 'hotel') window.HotelRooms.load(); },
  };

  return { canBuy: KIND.canBuy, open: () => window.RstOutsource.open(KIND), returnGrn: (grn, onDone) => window.RstOutsource.returnGrn(grn, onDone, KIND) };
})();
