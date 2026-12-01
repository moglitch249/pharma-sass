<?php
$code = file_get_contents('public/assets/js/pages/sales.js');

// Add the A4 button next to the receipt button
$code = str_replace(
    'footer += `<button class="btn btn-primary" id="print-btn" style="margin-right:auto">${iconHtml(\'printer\', 16)} ${t(\'print\')}</button>`;',
    'footer += `<button class="btn btn-primary" id="print-btn" style="margin-right:8px">${iconHtml(\'printer\', 16)} Receipt</button>`;' . "\n    " . 
    'footer += `<button class="btn btn-secondary" id="a4-print-btn" style="margin-right:auto">${iconHtml(\'printer\', 16)} A4 Invoice</button>`;',
    $code
);

$code = str_replace(
    'backdrop.querySelector(\'#print-btn\')?.addEventListener(\'click\', () => printReceipt(sale));',
    'backdrop.querySelector(\'#print-btn\')?.addEventListener(\'click\', () => printReceipt(sale));' . "\n      " .
    'backdrop.querySelector(\'#a4-print-btn\')?.addEventListener(\'click\', () => printInvoice(sale));',
    $code
);

// Append the printInvoice function
$a4Func = <<<EOT

function printInvoice(sale) {
  const w = window.open('', '_blank', 'width=800,height=900');
  if (!w) return;
  const items = (sale.items || []).map(i =>
    `<tr>
      <td style="padding:10px; border:1px solid #ccc;">\${escHtml(i.product_name)}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:center;">\${i.quantity}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:right;">\${fmt.currency(i.unit_price)}</td>
      <td style="padding:10px; border:1px solid #ccc; text-align:right;">\${fmt.currency(i.subtotal)}</td>
     </tr>`
  ).join('');

  w.document.write(`<!DOCTYPE html><html><head><meta charset="UTF-8"><title>\${t('invoice')} \${escHtml(sale.invoice_number || '')}</title>
    <style>
      body { font-family: Arial, sans-serif; font-size: 14px; max-width: 800px; margin: 0 auto; padding: 40px; color: #333; direction: \${getLang() === 'ar' ? 'rtl' : 'ltr'}; }
      .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0056b3; padding-bottom: 20px; margin-bottom: 30px; }
      .header h1 { margin: 0; color: #0056b3; font-size: 32px; }
      .invoice-details { margin-bottom: 40px; display: flex; justify-content: space-between; }
      table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
      th { background-color: #f8f9fa; padding: 12px; border: 1px solid #ccc; text-align: \${getLang() === 'ar' ? 'right' : 'left'}; }
      .total-section { width: 300px; margin-left: auto; margin-right: \${getLang() === 'ar' ? 'auto' : '0'}; border: 1px solid #ccc; padding: 20px; border-radius: 4px; }
      .total-row { display: flex; justify-content: space-between; margin-bottom: 10px; }
      .total-row.grand-total { font-size: 18px; font-weight: bold; border-top: 2px solid #eee; padding-top: 10px; margin-top: 10px; }
      @media print { body { padding: 0; max-width: 100%; width: 100%; } }
    </style></head><body>
    <div class="header">
      <div>
        <h1>PHARMA INC.</h1>
        <p>123 Medical Street, Health City<br>Phone: +1 234 567 890</p>
      </div>
      <div style="text-align:\${getLang() === 'ar' ? 'left' : 'right'}">
        <h2 style="margin:0; color:#555; font-size: 28px;">\${t('invoice')}</h2>
        <p>#\${escHtml(sale.invoice_number || '')}</p>
      </div>
    </div>
    <div class="invoice-details">
      <div>
        <strong>\${t('customer')}:</strong><br>
        \${sale.customer_name ? escHtml(sale.customer_name) : t('walk_in_customer')}
      </div>
      <div style="text-align:\${getLang() === 'ar' ? 'left' : 'right'}">
        <strong>\${t('date')}:</strong><br>
        \${fmt.datetime(sale.created_at)}
      </div>
    </div>
    <table>
      <thead>
        <tr>
          <th>\${t('item')}</th>
          <th style="text-align:center">\${t('quantity')}</th>
          <th style="text-align:right">\${t('unit_price')}</th>
          <th style="text-align:right">\${t('total')}</th>
        </tr>
      </thead>
      <tbody>\${items}</tbody>
    </table>
    <div class="total-section">
      <div class="total-row"><span>\${t('subtotal')}</span><span>\${fmt.currency(sale.subtotal)}</span></div>
      \${sale.discount_amount > 0 ? `<div class="total-row"><span>\${t('discount')}</span><span>-\${fmt.currency(sale.discount_amount)}</span></div>` : ''}
      \${sale.loyalty_redeem > 0 ? `<div class="total-row"><span>\${t('loyalty_points')}</span><span>-\${fmt.currency(sale.loyalty_redeem)}</span></div>` : ''}
      <div class="total-row grand-total"><span>\${t('total')}</span><span>\${fmt.currency(sale.total)}</span></div>
    </div>
    <div style="margin-top: 50px; text-align: center; color: #777; border-top: 1px solid #eee; padding-top: 20px;">
      \${t('thank_you_visit')}
    </div>
    <script>window.onload = function() { window.print(); setTimeout(()=>window.close(), 500); };<\/script></body></html>`);
  w.document.close();
}
EOT;

$code .= "\n" . $a4Func . "\n";
file_put_contents('public/assets/js/pages/sales.js', $code);
