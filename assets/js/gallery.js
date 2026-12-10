
document.addEventListener("DOMContentLoaded", () => {

    const gallery = document.querySelector(".bv-gallery");

    if (!gallery) return;

    const carousel = gallery.querySelector(".bv-carousel");

    const slides = Array.from(
        gallery.querySelectorAll(".bv-carousel__slide")
    );

    const prevBtn = gallery.querySelector(".prev");
    const nextBtn = gallery.querySelector(".next");

    const dotsContainer = gallery.querySelector(
        ".bv-carousel__dots"
    );

    const total = slides.length;
    if (!total) return;

    const counter = gallery.querySelector(".bv-carousel__counter");
    let current = 0;

    // CREATE DOTS
    dotsContainer.replaceChildren();

    slides.forEach((slide, index) => {
        const dot = document.createElement("button");

        dot.type = "button";
        dot.className = "bv-carousel__dot";
        dot.setAttribute(
            "aria-label",
            `Go to photo ${index + 1}: ${slide.querySelector("figcaption").textContent}`
        );

        dot.addEventListener("click", () => {
            updateCarousel(index);
        });

        dotsContainer.appendChild(dot);
    });

    const dots = Array.from(dotsContainer.children);

    // UPDATE CAROUSEL
    function updateCarousel(index) {

        current = (index + total) % total;

        const previous = (current - 1 + total) % total;
        const next = (current + 1) % total;

        slides.forEach((slide, i) => {

            slide.classList.remove(
                "is-active",
                "is-prev",
                "is-next"
            );

            if (i === current) {
                slide.classList.add("is-active");
                slide.removeAttribute("title");
            } else if (i === previous) {
                slide.classList.add("is-prev");
                slide.title = "Previous photo";
            } else if (i === next) {
                slide.classList.add("is-next");
                slide.title = "Next photo";
            } else {
                slide.removeAttribute("title");
            }

            slide.setAttribute(
                "aria-hidden",
                String(i !== current)
            );
        });

        if (counter) counter.textContent = `${current + 1} of ${total}: ${slides[current].querySelector("figcaption").textContent}`;

        dots.forEach((dot, i) => {
            const active = i === current;

            dot.classList.toggle("active", active);
            dot.setAttribute(
                "aria-pressed",
                String(active)
            );
        });
    }

    // NAVIGATION
    prevBtn.addEventListener("click", () => {
        updateCarousel(current - 1);
    });

    nextBtn.addEventListener("click", () => {
        updateCarousel(current + 1);
    });

    // SIDE PHOTOS: the photo on either side moves the carousel toward it.
    // Pointer only; keyboard and screen reader users keep the arrow buttons.
    const stage = gallery.querySelector(".bv-carousel__stage");
    let startX = null, suppressClick = false;
    slides.forEach(slide => {
        slide.addEventListener("click", () => {
            if (suppressClick) return;
            if (slide.classList.contains("is-prev")) updateCarousel(current - 1);
            else if (slide.classList.contains("is-next")) updateCarousel(current + 1);
        });
    });

    // SWIPE on touch and pen.
    stage.addEventListener("pointerdown", event => {
        if (event.pointerType === "mouse") return;
        startX = event.clientX;
    });
    stage.addEventListener("pointerup", event => {
        if (startX === null) return;
        const dx = event.clientX - startX;
        startX = null;
        if (Math.abs(dx) < 40) return;
        suppressClick = true;
        window.setTimeout(() => { suppressClick = false; }, 0);
        updateCarousel(dx < 0 ? current + 1 : current - 1);
    });
    stage.addEventListener("pointercancel", () => { startX = null; });

    // KEYBOARD NAVIGATION
    carousel.addEventListener("keydown", (event) => {
        if (event.key === "ArrowLeft") {
            event.preventDefault();
            updateCarousel(current - 1);
        }

        if (event.key === "ArrowRight") {
            event.preventDefault();
            updateCarousel(current + 1);
        }
    });

    updateCarousel(0);

});
