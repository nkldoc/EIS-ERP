Ext.validateSavedContractProductType = function () {
    var row = Ext.selectRow && (Ext.selectRow.data || Ext.selectRow.json);
    var purchase = Ext.getCmp('i_purchaseID'), product = Ext.getCmp('i_product_typeID');
    var purchaseValue = purchase && purchase.getValue(), productValue = product && product.getValue();
    var buying = Number(row && row.i_purchase) === 1 || Number(purchaseValue && purchaseValue.inputValue) === 1;
    if (!buying) return true;
    var saved = Number(row && row.i_product_type), selected = Number(productValue && productValue.inputValue);
    if ([1,2,3].indexOf(saved) < 0 || [1,2,3].indexOf(selected) < 0 || saved !== selected) {
        Ext.Msg.alert('กรุณาระบุของที่ได้มา', 'รายการจัดซื้อต้องระบุวัสดุ/ครุภัณฑ์ และกดบันทึกรายการในแท็บรายละเอียด PR ก่อน จากนั้นเปิด PR ใหม่เพื่อเพิ่มสัญญา');
        var tabs = Ext.getCmp('winChequeID');
        if (tabs) tabs.setActiveTab(0);
        if (product) { product.show(); product.focus(); }
        return false;
    }
    return true;
};
