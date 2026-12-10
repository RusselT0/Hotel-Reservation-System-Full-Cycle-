
document.addEventListener("DOMContentLoaded", () => {

    const navbar = document.querySelector(".navbar");

    if (!navbar) return;

    function updateNavbar() {

        if (window.scrollY > 50) {
            navbar.classList.add("is-scrolled");
        } else {
            navbar.classList.remove("is-scrolled");
        }

    }

    window.addEventListener(
        "scroll",
        updateNavbar,
        { passive: true }
    );

    // Account for the actual wrapped navigation height on smaller screens.
    if (navbar.classList.contains("public-navbar")) {
        function updateNavbarHeight() {
            document.documentElement.style.scrollPaddingTop = (navbar.offsetHeight + 16) + "px";
            document.documentElement.style.setProperty("--nav-h", navbar.offsetHeight + "px");
        }

        updateNavbarHeight();
        if (typeof ResizeObserver !== "undefined") {
            const observer = new ResizeObserver(updateNavbarHeight);
            observer.observe(navbar);
        } else {
            window.addEventListener("resize", updateNavbarHeight);
        }
    }

    // Check position when the page loads
    updateNavbar();

});
