document.addEventListener("DOMContentLoaded", function () {
    var root = document.getElementById("contact-fab");
    var toggle = document.getElementById("contact-fab-toggle");
    var menu = document.getElementById("contact-fab-menu");
    if (!root || !toggle || !menu) {
        return;
    }

    var fabGap = 22;

    function updateFabPosition() {
        var footer = document.querySelector(".site-footer");
        if (!footer) {
            root.style.bottom = fabGap + "px";
            return;
        }

        var footerRect = footer.getBoundingClientRect();
        var viewportHeight = window.innerHeight;

        if (footerRect.top < viewportHeight) {
            var lift = viewportHeight - footerRect.top + fabGap;
            root.style.bottom = lift + "px";
        } else {
            root.style.bottom = fabGap + "px";
        }
    }

    function setOpen(isOpen) {
        root.classList.toggle("is-open", isOpen);
        toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
        toggle.setAttribute("aria-label", isOpen ? "Tutup menu kontak" : "Buka menu kontak");
        menu.hidden = !isOpen;
    }

    toggle.addEventListener("click", function () {
        setOpen(!root.classList.contains("is-open"));
    });

    document.addEventListener("click", function (event) {
        if (!root.classList.contains("is-open")) {
            return;
        }
        if (root.contains(event.target)) {
            return;
        }
        setOpen(false);
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && root.classList.contains("is-open")) {
            setOpen(false);
        }
    });

    window.addEventListener("scroll", updateFabPosition, { passive: true });
    window.addEventListener("resize", updateFabPosition);
    updateFabPosition();
});
