document.addEventListener("DOMContentLoaded", function () {
    var lightbox = document.getElementById("sat-lightbox");
    var backdrop = document.getElementById("sat-lightbox-backdrop");
    var closeButton = document.getElementById("sat-lightbox-close");
    var lightboxImage = document.getElementById("sat-lightbox-img");
    var lightboxCaption = document.getElementById("sat-lightbox-caption");

    function openLightbox(src, alt, caption) {
        if (!lightbox || !lightboxImage || !lightboxCaption) return;
        lightboxImage.src = src;
        lightboxImage.alt = alt || caption || "Citra Satelit";
        lightboxCaption.textContent = caption || "";
        lightbox.classList.add("is-open");
        document.body.style.overflow = "hidden";
    }

    function closeLightbox() {
        if (!lightbox) return;
        lightbox.classList.remove("is-open");
        lightboxImage.src = "";
        document.body.style.overflow = "";
    }

    document.querySelectorAll(".sat-card-image-wrap").forEach(function (wrap) {
        var img = wrap.querySelector("img.sat-card-image");
        if (!img) return;

        function markLoaded() {
            wrap.classList.add("loaded");
            wrap.classList.remove("loading");
        }

        wrap.classList.add("loading");

        if (img.complete && img.naturalWidth) {
            markLoaded();
        } else {
            img.addEventListener("load", markLoaded);
            img.addEventListener("error", markLoaded);
        }
    });

    document.querySelectorAll(".sat-zoomable").forEach(function (item) {
        item.addEventListener("click", function () {
            var src = item.dataset.src || item.querySelector("img")?.src;
            var caption = item.dataset.caption || item.querySelector("img")?.alt;
            var alt = item.querySelector("img")?.alt || "Citra Satelit";
            if (src) {
                openLightbox(src, alt, caption);
            }
        });
    });

    function normalizeText(value) {
        return (value || "").toString().trim().toLowerCase();
    }

    var searchInput = document.getElementById("sat-search-input");
    var categorySelect = document.getElementById("sat-category-select");
    var cards = Array.from(document.querySelectorAll(".sat-card"));
    var categories = new Set();

    cards.forEach(function (card) {
        var label = card.querySelector(".sat-card-label")?.textContent?.trim() || "";
        var title = card.querySelector(".sat-card-title")?.textContent?.trim() || "";
        var caption = card.querySelector(".sat-card-image-wrap")?.dataset.caption?.trim() || "";
        card.dataset.category = label;
        card.dataset.title = title + " " + caption;
        if (label) {
            categories.add(label);
        }
    });

    if (categorySelect) {
        Array.from(categories).sort().forEach(function (category) {
            var option = document.createElement("option");
            option.value = category;
            option.textContent = category;
            categorySelect.appendChild(option);
        });
    }

    var statusElement = document.getElementById("sat-search-status");

    function setStatus(message, isLoading) {
        if (!statusElement) return;
        statusElement.textContent = message;
        statusElement.classList.add("is-visible");
        statusElement.classList.toggle("is-loading", Boolean(isLoading));
    }

    function clearStatus() {
        if (!statusElement) return;
        statusElement.textContent = "";
        statusElement.classList.remove("is-visible", "is-loading");
    }

    function filterSatelitCards(searchValue, selectedCategory) {
        searchValue = normalizeText(searchValue || "");
        selectedCategory = selectedCategory || "all";
        var visibleCount = 0;

        cards.forEach(function (card) {
            var title = normalizeText(card.dataset.title);
            var category = normalizeText(card.dataset.category);
            var matchesCategory = selectedCategory === "all" || category === normalizeText(selectedCategory);
            var matchesSearch = searchValue === "" || title.includes(searchValue) || category.includes(searchValue);
            var show = matchesCategory && matchesSearch;
            card.style.display = show ? "" : "none";
            if (show) {
                visibleCount += 1;
            }
        });

        if (visibleCount === 0) {
            setStatus("Tidak ada hasil yang cocok.", false);
        } else {
            setStatus("Menampilkan " + visibleCount + " hasil.", false);
        }
    }

    function searchSatelit() {
        if (!searchInput || !categorySelect) return;
        var query = searchInput.value;
        var category = categorySelect.value;
        setStatus("Mencari...", true);
        setTimeout(function () {
            filterSatelitCards(query, category);
        }, 240);
    }

    if (searchInput) {
        searchInput.addEventListener("keydown", function (event) {
            if (event.key === "Enter") {
                event.preventDefault();
                searchSatelit();
            }
        });
    }

    if (categorySelect) {
        categorySelect.addEventListener("change", function () {
            var query = searchInput?.value || "";
            searchSatelit();
        });
    }

    if (backdrop) {
        backdrop.addEventListener("click", closeLightbox);
    }

    if (closeButton) {
        closeButton.addEventListener("click", closeLightbox);
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeLightbox();
        }
    });
});
