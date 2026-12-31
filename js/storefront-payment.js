(function () {
    'use strict';
    const button = document.getElementById('sf-pay');
    const configNode = document.getElementById('sf-pay-config');
    const message = document.getElementById('sf-pay-message');
    if (!button || !configNode || !message) return;
    const config = JSON.parse(configNode.textContent);
    function loadGateway() {
        if (window.Razorpay) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://checkout.razorpay.com/v1/checkout.js';
            script.onload = resolve;
            script.onerror = () => reject(new Error('Unable to load the payment provider.'));
            document.head.appendChild(script);
        });
    }
    button.addEventListener('click', async () => {
        button.disabled = true;
        message.textContent = 'Opening payment…';
        try {
            const start = new FormData();
            start.set('csrf', config.csrf);
            start.set('order_id', config.local_order_id);
            const response = await fetch('commerce-payment-start.php', {method: 'POST', body: start, credentials: 'same-origin'});
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'Unable to start payment.');
            Object.assign(config, result.config);
            await loadGateway();
            const checkout = new window.Razorpay({
                key: config.key, 
                order_id: config.order_id, 
                amount: config.amount,
                currency: config.currency, 
                name: config.name, 
                description: config.description,
                prefill: config.prefill,
                modal: {ondismiss: () => { button.disabled = false; message.textContent = 'Payment was not completed.'; }},
                handler: async response => {
                    try {
                        const body = new FormData();
                        body.set('csrf', config.csrf);
                        body.set('order_id', config.local_order_id);
                        body.set('payment_id', response.razorpay_payment_id || '');
                        body.set('signature', response.razorpay_signature || '');
                        const res = await fetch('commerce-payment-verify.php', {method: 'POST', body, credentials: 'same-origin'});
                        const data = await res.json();
                        if (!res.ok || !data.ok) throw new Error(data.message || 'Payment verification is pending.');
                        window.location.assign(data.redirect);
                    } catch (error) {
                        message.textContent = error.message + ' Check your order status before retrying.';
                        button.disabled = false;
                    }
                }
            });
            checkout.on('payment.failed', () => {
                message.textContent = 'Payment failed. Check your order status before retrying.';
                button.disabled = false;
            });
            checkout.open();
        } catch (error) {
            message.textContent = error.message;
            button.disabled = false;
        }
    });
}());
