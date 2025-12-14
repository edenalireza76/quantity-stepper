jQuery(document).ready(function($){

    // textarea ای که ووکامرس برای ما ساخت
    var $ta = $('#wc_qs_categories');

    // مخفی کردن textarea اصلی، اما نگه داشتنش برای submit فرم
    $ta.hide();

    // ایجاد select element جایگزین
    var $select = $('<select multiple id="wc_qs_select" style="width:100%;"></select>');
    $ta.after($select);

    // مقدار اولیه (CSV ids) را می‌گیریم و برای پر کردن select استفاده می‌کنیم
    var initial = wc_qs_vars.selected || '';
    var initial_ids = [];
    if ( initial.length > 0 ) {
        initial_ids = initial.split(',').map(function(i){ return i.trim(); }).filter(Boolean);
    }

    // initialize select2 with AJAX
    $select.select2({
        placeholder: 'جستجو و انتخاب دسته‌ها...',
        ajax: {
            url: wc_qs_vars.ajax_url,
            dataType: 'json',
            delay: 250,
            data: function(params) {
                return {
                    action: 'wc_qs_search_cats',
                    nonce: wc_qs_vars.nonce,
                    q: params.term
                };
            },
            processResults: function(data) {
                return {
                    results: data
                };
            },
            cache: true
        },
        minimumInputLength: 0,
        width: 'resolve'
    });

    // اگر مقداری ذخیره شده بود، باید نام دسته‌ها را با درخواست AJAX بگیریم
    if ( initial_ids.length > 0 ) {
        $.ajax({
            url: wc_qs_vars.ajax_url,
            dataType: 'json',
            data: {
                action: 'wc_qs_search_cats',
                nonce: wc_qs_vars.nonce,
                q: '' // search empty و سپس فیلتر دستی
            }
        }).done(function(resp){
            // از بین ریختن پاسخ کامل ممکنه زیاد باشه؛ اما ما فقط آی‌دی‌های مورد نیاز را پیدا می‌کنیم
            // برای هر id، یک درخواست جداگانه داشته باشیم (معمولاً تعداد کم خواهد بود)
            initial_ids.forEach(function(id){
                // درخواست term با term_id
                $.ajax({
                    url: wc_qs_vars.ajax_url,
                    dataType: 'json',
                    data: { action: 'wc_qs_search_cats', nonce: wc_qs_vars.nonce, q: '' }
                }).done(function(all){
                    // find in 'all'
                    var found = null;
                    for (var i=0;i<all.length;i++){
                        if (String(all[i].id) === String(id)) {
                            found = all[i];
                            break;
                        }
                    }
                    if (found) {
                        var option = new Option(found.text, found.id, true, true);
                        $select.append(option).trigger('change');
                    } else {
                        // fallback: make a simple option id-only
                        var option2 = new Option('دسته #' + id, id, true, true);
                        $select.append(option2).trigger('change');
                    }
                });
            });
        });
    }

    // وقتی فرم تنظیمات ذخیره می‌شود، لیست انتخاب‌شده را در textarea قرار بده (CSV)
    $('form#mainform').on('submit', function(){
        var vals = $select.val() || [];
        $ta.val( vals.join(',') );
    });

});
