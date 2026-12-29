/* Annual labels for legacy expense combos; IDs and the original lookup filters stay intact. */
(function () {
  var lookupTypes = /^(po_expense|po_expense_lv1|po_expense_expire|po_expense_catalog|bg_expense|bg_expense_expire|bg_expense_lv4)$/;
  var yearNames = /^(i_year|i_yyyy|i_budget_year|bg_year)(ID)?$/;
  function normalize(value) {
    var year = Number(value);
    if (year >= 2400) year -= 543;
    return year >= 1900 && year <= 2200 && year === Math.floor(year) ? year : null;
  }
  function selectedYear(combo) {
    var parent = combo.ownerCt;
    while (parent) {
      var fields = parent.findBy ? parent.findBy(function (field) {
        return field !== combo && typeof field.getValue === 'function' &&
          (yearNames.test(field.hiddenName || '') || yearNames.test(field.name || '') || yearNames.test(field.id || ''));
      }) : [];
      for (var index = 0; index < fields.length; index++) {
        var year = normalize(fields[index].getValue());
        if (year) return year;
      }
      parent = parent.ownerCt;
    }
    var params = combo.store.baseParams || {};
    var now = new Date();
    return normalize(params.i_year) || normalize(params.i_yyyy) || normalize(params.i_budget_year) ||
      normalize(Ext.bgYear) || normalize(Ext.session && Ext.session.bg_year) ||
      now.getFullYear() + (now.getMonth() >= 9 ? 1 : 0);
  }
  function attach(combo) {
    var store = combo.store, params = store && store.baseParams;
    if (!params || !lookupTypes.test(params.type || '') || combo.mode !== 'local') return;
    // Scope to the application's expense lookup APIs, never arbitrary remote stores.
    var url = store.url || (store.proxy && store.proxy.url) || '';
    if (!/(^|\/)All[^/]*\.php(?:\?|$)/i.test(url)) return;
    combo.on('beforequery', function (query) {
      var store = combo.store;
      if (!store || !store.baseParams || !lookupTypes.test(store.baseParams.type || '')) return;
      var year = selectedYear(combo);
      if (store.expenseNameYear === year) return;
      query.cancel = true;
      if (store.expenseNameLoading) return false;
      store.expenseNameLoading = true;
      var value = combo.getValue();
      // Use a separate name-year parameter so budget/filter years retain their meaning.
      store.load({
        params: {expense_name_year: year},
        callback: function (records, options, success) {
          store.expenseNameLoading = false;
          if (!success) {
            Ext.Msg.alert('แจ้งเตือน', 'โหลดรายการค่าใช้จ่ายตามปีงบประมาณไม่สำเร็จ กรุณาลองอีกครั้ง');
            return;
          }
          store.expenseNameYear = year;
          if (combo.isDestroyed) return;
          if (combo.store !== store) { combo.onTriggerClick(); return; }
          if (selectedYear(combo) !== year) { combo.onTriggerClick(); return; }
          if (value !== '' && value !== null && value !== undefined) combo.setValue(value);
          combo.onTriggerClick();
        }
      });
      return false;
    });
  }
  var initComponent = Ext.form.ComboBox.prototype.initComponent;
  Ext.override(Ext.form.ComboBox, {
    initComponent: function () {
      initComponent.apply(this, arguments);
      attach(this);
    }
  });
  Ext.SuppliesExpenseListYear = {normalize: normalize, selectedYear: selectedYear};
})();
