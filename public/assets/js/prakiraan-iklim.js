document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-iklim-slider]").forEach(function (slider) {
        const outer = slider.querySelector("[data-slide-track]") ? slider.querySelector("[data-slide-track]").parentElement : null;
        const track = slider.querySelector("[data-slide-track]");
        const prevBtn = slider.querySelector("[data-slide-prev]");
        const nextBtn = slider.querySelector("[data-slide-next]");
        const dotsContainer = slider.querySelector("[data-slide-dots]");

        if (!outer || !track) return;

        const items = Array.from(track.children);
        if (items.length <= 1) {
            if (prevBtn) prevBtn.style.display = "none";
            if (nextBtn) nextBtn.style.display = "none";
            if (dotsContainer) dotsContainer.style.display = "none";
            return;
        }

        // 1. Buat indikator dot dinamis
        items.forEach(function (_, i) {
            const dot = document.createElement("button");
            dot.type = "button";
            dot.className = "iklim-slider-dot" + (i === 0 ? " active" : "");
            dot.setAttribute("aria-label", "Halaman " + (i + 1));
            dot.addEventListener("click", function () {
                const itemWidth = items[0].offsetWidth;
                outer.scrollTo({
                    left: i * itemWidth,
                    behavior: "smooth"
                });
            });
            if (dotsContainer) dotsContainer.appendChild(dot);
        });

        const dots = dotsContainer ? Array.from(dotsContainer.children) : [];

        // 2. Fungsi update status tombol & dots
        function updateIndicators() {
            const scrollLeft = outer.scrollLeft;
            const itemWidth = items[0].offsetWidth || 1;
            const activeIndex = Math.round(scrollLeft / itemWidth);

            // Update dots
            dots.forEach(function (dot, i) {
                dot.classList.toggle("active", i === activeIndex);
            });

            // Update buttons
            if (prevBtn) {
                prevBtn.disabled = (scrollLeft <= 5);
            }
            if (nextBtn) {
                const maxScrollLeft = outer.scrollWidth - outer.clientWidth;
                nextBtn.disabled = (scrollLeft >= maxScrollLeft - 5);
            }
        }

        // 3. Event scroll listener
        outer.addEventListener("scroll", updateIndicators);
        window.addEventListener("resize", updateIndicators);
        // Initial run
        setTimeout(updateIndicators, 100);

        // 4. Tombol klik prev/next
        if (prevBtn) {
            prevBtn.addEventListener("click", function () {
                const itemWidth = items[0].offsetWidth;
                outer.scrollBy({
                    left: -itemWidth,
                    behavior: "smooth"
                });
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener("click", function () {
                const itemWidth = items[0].offsetWidth;
                outer.scrollBy({
                    left: itemWidth,
                    behavior: "smooth"
                });
            });
        }

        // 5. Wheel translation: Translate vertical wheel scroll into horizontal scroll
        outer.addEventListener("wheel", function (e) {
            // Hanya cegah scroll vertikal jika slider bisa di-scroll horizontal
            const maxScrollLeft = outer.scrollWidth - outer.clientWidth;
            if (maxScrollLeft > 0) {
                if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
                    e.preventDefault();
                    outer.scrollBy({
                        left: e.deltaY,
                        behavior: "auto" // Auto untuk pergerakan roda mouse instan
                    });
                }
            }
        }, { passive: false });

        // 6. Touch swipe drag support for desktop mouse
        let isDown = false;
        let startX;
        let scrollLeft;

        outer.addEventListener("mousedown", function (e) {
            isDown = true;
            outer.style.scrollBehavior = "auto"; // Nonaktifkan smooth saat menarik
            startX = e.pageX - outer.offsetLeft;
            scrollLeft = outer.scrollLeft;
        });

        outer.addEventListener("mouseleave", function () {
            isDown = false;
        });

        outer.addEventListener("mouseup", function () {
            isDown = false;
            outer.style.scrollBehavior = "smooth";
            
            // Snap ke slide terdekat saat mouse dilepas
            const itemWidth = items[0].offsetWidth || 1;
            const activeIndex = Math.round(outer.scrollLeft / itemWidth);
            outer.scrollTo({
                left: activeIndex * itemWidth,
                behavior: "smooth"
            });
        });

        outer.addEventListener("mousemove", function (e) {
            if (!isDown) return;
            e.preventDefault();
            const x = e.pageX - outer.offsetLeft;
            const walk = (x - startX) * 1.5; // Kecepatan scroll
            outer.scrollLeft = scrollLeft - walk;
        });
    });
});
