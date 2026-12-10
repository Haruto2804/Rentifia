document.querySelectorAll('[data-password]').forEach((button) => {
    const input = document.getElementById(button.dataset.password);
    button.hidden = false;
    button.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.textContent = visible ? 'Ẩn' : 'Hiện';
        button.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        button.setAttribute('aria-pressed', String(visible));
    });
});

const confirmation = document.querySelector('[data-confirm-password]');
if (confirmation) {
    const password = document.getElementById(confirmation.dataset.confirmPassword);
    const checkConfirmation = () => {
        confirmation.setCustomValidity(confirmation.value && confirmation.value !== password.value
            ? 'Mật khẩu xác nhận không khớp.'
            : '');
    };
    password.addEventListener('input', checkConfirmation);
    confirmation.addEventListener('input', checkConfirmation);
}

const resendButton = document.querySelector('[data-resend-seconds]');
if (resendButton) {
    const availableAt = Date.now() + Number(resendButton.dataset.resendSeconds) * 1000;
    const updateResend = () => {
        const remaining = Math.max(0, Math.ceil((availableAt - Date.now()) / 1000));
        resendButton.disabled = remaining > 0;
        resendButton.textContent = remaining > 0 ? `Gửi lại mã (${remaining} giây)` : 'Gửi lại mã';
    };
    updateResend();
    if (resendButton.disabled) {
        const timer = setInterval(() => {
            updateResend();
            if (!resendButton.disabled) clearInterval(timer);
        }, 1000);
    }
}

const returnNotice = document.querySelector('[data-return-url]');
if (returnNotice) {
    const counter = returnNotice.querySelector('[data-countdown]');
    const stopButton = returnNotice.querySelector('button');
    let remaining = 5;
    returnNotice.hidden = false;
    const timer = setInterval(() => {
        remaining -= 1;
        counter.textContent = String(remaining);
        if (remaining === 0) {
            clearInterval(timer);
            window.location.assign(returnNotice.dataset.returnUrl);
        }
    }, 1000);
    stopButton.addEventListener('click', () => {
        clearInterval(timer);
        returnNotice.hidden = true;
    });
}
