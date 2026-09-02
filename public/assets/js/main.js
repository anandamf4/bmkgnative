(function () {
    var dropdownItems = document.querySelectorAll(".dropdown");
    var submenuItems = document.querySelectorAll(".dropdown-submenu");

    function closeAllSubmenus(exceptItem) {
        submenuItems.forEach(function (sub) {
            if (sub !== exceptItem) {
                sub.classList.remove("open");
            }
        });
    }

    function closeAllDropdowns() {
        dropdownItems.forEach(function (item) {
            item.classList.remove("open");
            item.classList.remove("is-loading");
            var trigger = item.querySelector("a");
            if (trigger) {
                trigger.setAttribute("aria-expanded", "false");
            }

            if (item.loadingTimer) {
                clearTimeout(item.loadingTimer);
                item.loadingTimer = null;
            }
        });
        closeAllSubmenus();
    }

    dropdownItems.forEach(function (item) {
        var trigger = item.querySelector("a");
        if (!trigger) {
            return;
        }

        trigger.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();

            var isOpen = item.classList.contains("open");
            closeAllDropdowns();

            if (!isOpen) {
                item.classList.add("is-loading");
                item.loadingTimer = setTimeout(function () {
                    item.classList.remove("is-loading");
                    item.classList.add("open");
                    trigger.setAttribute("aria-expanded", "true");
                }, 180);
            }
        });
    });

    submenuItems.forEach(function (sub) {
        var subTrigger = sub.querySelector(".submenu-toggle");
        if (!subTrigger) {
            return;
        }

        subTrigger.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();

            var isOpen = sub.classList.contains("open");
            closeAllSubmenus(sub);

            if (!isOpen) {
                sub.classList.add("open");
                
                // Cek overflow kanan di desktop (lebar > 992px)
                if (window.innerWidth > 992) {
                    var menu = sub.querySelector(".submenu-menu");
                    if (menu) {
                        menu.classList.remove("open-left");
                        var rect = menu.getBoundingClientRect();
                        if (rect.right > window.innerWidth) {
                            menu.classList.add("open-left");
                        }
                    }
                }
            } else {
                sub.classList.remove("open");
            }
        });
    });

    document.addEventListener("click", function (event) {
        if (!event.target.closest(".dropdown") && !event.target.closest(".dropdown-submenu")) {
            closeAllDropdowns();
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeAllDropdowns();
        }
    });

    var dayNames = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
    var monthNames = [
        "Januari",
        "Februari",
        "Maret",
        "April",
        "Mei",
        "Juni",
        "Juli",
        "Agustus",
        "September",
        "Oktober",
        "November",
        "Desember"
    ];

    function padZero(value) {
        return value < 10 ? "0" + value : String(value);
    }

    function updateTimebar() {
        var dateElement = document.getElementById("date-display");
        var clockElement = document.getElementById("clock-display");
        if (!dateElement || !clockElement) {
            return;
        }

        var now = new Date();
        var utcDate = new Date(now.getTime() + now.getTimezoneOffset() * 60000);
        var wibDate = new Date(utcDate.getTime() + 7 * 60 * 60000);

        var dayName = dayNames[wibDate.getDay()];
        var dayNumber = padZero(wibDate.getDate());
        var monthName = monthNames[wibDate.getMonth()];
        var year = wibDate.getFullYear();

        var wibTime = [
            padZero(wibDate.getHours()),
            padZero(wibDate.getMinutes()),
            padZero(wibDate.getSeconds())
        ].join(" : ");

        var utcTime = [
            padZero(utcDate.getUTCHours()),
            padZero(utcDate.getUTCMinutes()),
            padZero(utcDate.getUTCSeconds())
        ].join(" : ");

        dateElement.textContent = dayName + ", " + dayNumber + " " + monthName + " " + year;
        clockElement.textContent = "STANDAR WAKTU INDONESIA " + wibTime + " / " + utcTime + " UTC";
    }

    updateTimebar();
    setInterval(updateTimebar, 1000);

    function openModal(modal) {
        if (!modal) return;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        document.body.classList.add("modal-open");
    }

    function closeModal(modal) {
        if (!modal) return;
        const active = document.activeElement;
        if (modal.contains(active)) {
            active.blur();
        }
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
        document.body.classList.remove("modal-open");
    }

    document.addEventListener("click", function (event) {
        var openBtn = event.target.closest("[data-modal-open]");
        if (openBtn) {
            var selector = openBtn.getAttribute("data-modal-open");
            var modal = selector ? document.querySelector(selector) : null;
            openModal(modal);
            return;
        }

        if (event.target.closest("[data-modal-close]")) {
            var activeModal = event.target.closest(".modal");
            closeModal(activeModal);
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            var activeModal = document.querySelector(".modal.is-open");
            closeModal(activeModal);
        }
    });

    function initPegawaiCreateLeaderField() {
        var divisiSelect = document.getElementById("pegawai-divisi-create");
        var field = document.getElementById("pegawai-leader-field");
        var jabatanSelect = document.getElementById("pegawai-jabatan-create");
        var label = document.getElementById("pegawai-leader-label");

        if (!divisiSelect || !field || !jabatanSelect || !label) {
            return;
        }

        function setHidden(hidden) {
            field.classList.toggle("is-hidden", hidden);
            if (hidden) {
                jabatanSelect.value = "none";
            }
        }

        function setOptions(options) {
            while (jabatanSelect.firstChild) {
                jabatanSelect.removeChild(jabatanSelect.firstChild);
            }
            options.forEach(function (opt) {
                var o = document.createElement("option");
                o.value = opt.value;
                o.textContent = opt.label;
                jabatanSelect.appendChild(o);
            });
        }

        function update() {
            var divisi = divisiSelect.value || "";
            var hasKatimForecast = field.getAttribute("data-has-katim-forecast") === "1";
            var hasKatimObservasi = field.getAttribute("data-has-katim-observasi") === "1";
            var hasKasubbagTU = field.getAttribute("data-has-kasubbag-tu") === "1";

            // default hidden
            if (!divisi || divisi === "Kasmet") {
                setHidden(true);
                return;
            }

            if (divisi === "Forecast") {
                if (hasKatimForecast) {
                    setHidden(true);
                    return;
                }
                label.textContent = "Opsi Katim (Forecast)";
                setOptions([
                    { value: "none", label: "Tidak Ada" },
                    { value: "katim", label: "Katim" }
                ]);
                setHidden(false);
                return;
            }

            if (divisi === "Observasi") {
                if (hasKatimObservasi) {
                    setHidden(true);
                    return;
                }
                label.textContent = "Opsi Katim (Observasi)";
                setOptions([
                    { value: "none", label: "Tidak Ada" },
                    { value: "katim", label: "Katim" }
                ]);
                setHidden(false);
                return;
            }

            if (divisi === "TU") {
                if (hasKasubbagTU) {
                    setHidden(true);
                    return;
                }
                label.textContent = "Opsi Kasubbag (TU)";
                setOptions([
                    { value: "none", label: "Tidak Ada" },
                    { value: "kasubbag", label: "Kasubbag" }
                ]);
                setHidden(false);
                return;
            }

            setHidden(true);
        }

        divisiSelect.addEventListener("change", update);

        // Reset when modal opens (so default state is hidden)
        document.addEventListener("click", function (event) {
            var openBtn = event.target.closest("[data-modal-open=\"#modal-pegawai-create\"]");
            if (openBtn) {
                divisiSelect.value = "";
                setHidden(true);
            }
        });
    }

    initPegawaiCreateLeaderField();

    // Kebab Menu Dropdown Handler (Admin Dashboard Tables)
    function closeAllKebabs(exceptWrap) {
        document.querySelectorAll(".kebab-dropdown.open").forEach(function (dd) {
            if (!exceptWrap || !exceptWrap.contains(dd)) {
                dd.classList.remove("open");
            }
        });
    }

    document.addEventListener("click", function (e) {
        var kebabBtn = e.target.closest(".kebab-btn");
        if (kebabBtn) {
            e.preventDefault();
            e.stopPropagation();
            var wrap = kebabBtn.closest(".kebab-menu-wrap");
            var dropdown = wrap ? wrap.querySelector(".kebab-dropdown") : null;
            if (dropdown) {
                var isOpen = dropdown.classList.contains("open");
                closeAllKebabs();
                if (!isOpen) {
                    dropdown.classList.add("open");
                }
            }
            return;
        }

        // Clicking an action item inside dropdown
        if (e.target.closest(".kebab-dropdown-item")) {
            closeAllKebabs();
            return;
        }

        // Click outside any kebab
        if (!e.target.closest(".kebab-menu-wrap")) {
            closeAllKebabs();
        }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            closeAllKebabs();
        }
    });
})();
