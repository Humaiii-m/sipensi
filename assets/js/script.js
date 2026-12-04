document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-password-toggle]").forEach(function (button) {
        button.addEventListener("click", function () {
            const inputId = button.getAttribute("data-password-toggle");
            const passwordInput = document.getElementById(inputId);

            if (!(passwordInput instanceof HTMLInputElement)) {
                return;
            }

            const shouldShow = passwordInput.type === "password";
            passwordInput.type = shouldShow ? "text" : "password";
            button.textContent = shouldShow ? "Sembunyikan" : "Tampilkan";
            button.setAttribute("aria-label", shouldShow ? "Sembunyikan password" : "Tampilkan password");
            button.setAttribute("aria-pressed", shouldShow ? "true" : "false");
        });
    });
});