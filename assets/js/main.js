/* Complete Care Clinic — site interactions */
(function () {
  "use strict";

  var doc = document;
  var root = doc.documentElement;
  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- Header state ---------- */
  var header = doc.querySelector("[data-header]");
  var ticking = false;
  var headerOn = 32;
  var headerOff = 8;

  function updateHeader() {
    if (!header) return;
    var y = window.pageYOffset || doc.documentElement.scrollTop || 0;
    var scrolled = header.classList.contains("is-scrolled");

    if (!scrolled && y > headerOn) {
      header.classList.add("is-scrolled");
    } else if (scrolled && y < headerOff) {
      header.classList.remove("is-scrolled");
    }

    ticking = false;
  }

  if (header) {
    updateHeader();
    window.addEventListener(
      "scroll",
      function () {
        if (!ticking) {
          ticking = true;
          window.requestAnimationFrame(updateHeader);
        }
      },
      { passive: true }
    );
  }

  /* ---------- Mobile navigation ---------- */
  var toggle = doc.querySelector("[data-nav-toggle]");
  var panel = doc.querySelector("[data-mobile-nav]");
  var closeBtn = doc.querySelector("[data-nav-close]");
  var lastFocused = null;

  function setNav(open) {
    if (!toggle || !panel) return;
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    panel.classList.toggle("is-open", open);
    panel.setAttribute("aria-hidden", open ? "false" : "true");
    doc.body.classList.toggle("nav-open", open);

    if (open) {
      lastFocused = doc.activeElement;
      window.setTimeout(function () {
        if (closeBtn) closeBtn.focus();
      }, 60);
    } else if (lastFocused) {
      lastFocused.focus();
    }
  }

  if (toggle && panel) {
    toggle.addEventListener("click", function () {
      setNav(toggle.getAttribute("aria-expanded") !== "true");
    });

    if (closeBtn) {
      closeBtn.addEventListener("click", function () {
        setNav(false);
      });
    }

    panel.querySelectorAll("a").forEach(function (link) {
      link.addEventListener("click", function () {
        setNav(false);
      });
    });

    doc.addEventListener("keydown", function (event) {
      if (!panel.classList.contains("is-open")) return;

      if (event.key === "Escape") {
        setNav(false);
        return;
      }

      if (event.key !== "Tab") return;

      var focusable = panel.querySelectorAll(
        'a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])'
      );
      if (!focusable.length) return;

      var first = focusable[0];
      var last = focusable[focusable.length - 1];

      if (event.shiftKey && doc.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && doc.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    window.addEventListener("resize", function () {
      if (window.innerWidth > 1120 && panel.classList.contains("is-open")) {
        setNav(false);
      }
    });
  }

  /* ---------- Reveal on scroll ---------- */
  var reveals = Array.prototype.slice.call(doc.querySelectorAll("[data-reveal]"));

  function revealAll() {
    reveals.forEach(function (el) {
      el.classList.add("is-revealed");
    });
  }

  if (reveals.length) {
    if (reduceMotion || !("IntersectionObserver" in window)) {
      revealAll();
    } else {
      var observer = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var el = entry.target;
            var parent = el.parentElement;
            var delay = 0;

            if (parent) {
              var siblings = Array.prototype.filter.call(parent.children, function (child) {
                return child.hasAttribute && child.hasAttribute("data-reveal");
              });
              var index = siblings.indexOf(el);
              if (index > 0) delay = Math.min(index * 0.07, 0.28);
            }

            el.style.setProperty("--reveal-delay", delay + "s");
            el.classList.add("is-revealed");
            observer.unobserve(el);
          });
        },
        { threshold: 0.1, rootMargin: "0px 0px -36px 0px" }
      );

      reveals.forEach(function (el) {
        observer.observe(el);
      });

      window.setTimeout(function () {
        reveals.forEach(function (el) {
          if (!el.classList.contains("is-revealed")) {
            var rect = el.getBoundingClientRect();
            if (rect.top < window.innerHeight) el.classList.add("is-revealed");
          }
        });
      }, 1200);
    }
  }

  /* ---------- Current year ---------- */
  doc.querySelectorAll("[data-year]").forEach(function (el) {
    el.textContent = new Date().getFullYear();
  });

  /* ---------- Enquiry form ---------- */
  var form = doc.querySelector("[data-enquiry-form]");

  if (form) {
    var status = form.querySelector("[data-form-status]");
    var submitBtn = form.querySelector('[type="submit"]');
    var submitLabel = submitBtn ? submitBtn.innerHTML : "";
    var startedAt = form.querySelector('[name="started_at"]');
    var pageUrl = form.querySelector('[name="page_url"]');

    if (startedAt) startedAt.value = String(Date.now());
    if (pageUrl) pageUrl.value = window.location.href;

    function showStatus(message, type) {
      if (!status) return;
      status.textContent = message;
      status.classList.remove("is-success", "is-error");
      status.classList.add("is-visible", type === "success" ? "is-success" : "is-error");
      status.setAttribute("role", type === "success" ? "status" : "alert");
    }

    function clearStatus() {
      if (!status) return;
      status.textContent = "";
      status.classList.remove("is-visible", "is-success", "is-error");
    }

    function setFieldError(field, message) {
      if (!field) return;
      var wrap = field.closest(".field");
      var error = wrap ? wrap.querySelector(".field__error") : null;
      if (wrap) wrap.classList.add("has-error");
      field.setAttribute("aria-invalid", "true");
      if (error && message) error.textContent = message;
    }

    function clearFieldError(field) {
      if (!field) return;
      var wrap = field.closest(".field");
      if (wrap) wrap.classList.remove("has-error");
      field.removeAttribute("aria-invalid");
    }

    function clearAllErrors() {
      form.querySelectorAll(".has-error").forEach(function (el) {
        el.classList.remove("has-error");
      });
      form.querySelectorAll('[aria-invalid="true"]').forEach(function (el) {
        el.removeAttribute("aria-invalid");
      });
    }

    form.querySelectorAll("input, select, textarea").forEach(function (field) {
      field.addEventListener("input", function () {
        if (field.getAttribute("aria-invalid") === "true" && field.checkValidity()) {
          clearFieldError(field);
        }
      });
      field.addEventListener("change", function () {
        if (field.getAttribute("aria-invalid") === "true" && field.checkValidity()) {
          clearFieldError(field);
        }
      });
    });

    form.addEventListener("submit", function (event) {
      event.preventDefault();
      clearStatus();
      clearAllErrors();

      var invalid = null;
      form.querySelectorAll("input, select, textarea").forEach(function (field) {
        if (field.type === "hidden" || field.type === "submit" || field.name === "website") return;
        if (!field.checkValidity()) {
          setFieldError(field, field.validationMessage);
          if (!invalid) invalid = field;
        }
      });

      if (invalid) {
        invalid.focus();
        showStatus("Please check the highlighted fields and try again.", "error");
        return;
      }

      if (startedAt) startedAt.value = startedAt.value || String(Date.now());

      if (submitBtn) {
        submitBtn.setAttribute("aria-busy", "true");
        submitBtn.disabled = true;
        submitBtn.textContent = "Sending…";
      }

      var data = new FormData(form);

      fetch(form.getAttribute("action") || "contact.php", {
        method: "POST",
        body: data,
        headers: { Accept: "application/json" },
        credentials: "same-origin"
      })
        .then(function (response) {
          return response.json().then(function (body) {
            return { response: response, body: body };
          });
        })
        .then(function (result) {
          if (result.response.ok && result.body.ok) {
            form.reset();
            if (startedAt) startedAt.value = "";
            showStatus(result.body.message || "Thank you. Your enquiry has been sent.", "success");
            status.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "nearest" });
            return;
          }

          if (result.body.errors) {
            Object.keys(result.body.errors).forEach(function (key) {
              var field = form.querySelector('[name="' + key + '"]');
              if (field) setFieldError(field, result.body.errors[key]);
            });
            var first = form.querySelector(".has-error input, .has-error select, .has-error textarea");
            if (first) first.focus();
          }

          showStatus(result.body.message || "Sorry, your enquiry could not be sent. Please try again.", "error");
        })
        .catch(function () {
          showStatus(
            "Sorry, something went wrong. Please try again, or email romonaj@completecareclinic.co.za directly.",
            "error"
          );
        })
        .finally(function () {
          if (submitBtn) {
            submitBtn.removeAttribute("aria-busy");
            submitBtn.disabled = false;
            submitBtn.innerHTML = submitLabel;
          }
        });
    });
  }

  /* ---------- Cookie consent ---------- */
  var consentKey = "ccc-consent-v1";
  var cookieBanner = doc.querySelector("[data-cookie-banner]");

  function readConsent() {
    try {
      return window.localStorage.getItem(consentKey);
    } catch (error) {
      return null;
    }
  }

  function saveConsent(value) {
    try {
      window.localStorage.setItem(consentKey, value);
    } catch (error) {}

    if (cookieBanner) {
      if (cookieBanner.contains(doc.activeElement)) doc.activeElement.blur();
      cookieBanner.hidden = true;
    }
  }

  function openCookieBanner(focusAccept) {
    if (!cookieBanner) return;
    cookieBanner.hidden = false;

    if (focusAccept) {
      var accept = cookieBanner.querySelector("[data-cookie-accept]");
      if (accept) accept.focus();
    }
  }

  if (cookieBanner && !readConsent()) openCookieBanner(false);

  doc.querySelectorAll("[data-cookie-accept]").forEach(function (button) {
    button.addEventListener("click", function () {
      saveConsent("accepted");
    });
  });

  doc.querySelectorAll("[data-cookie-decline]").forEach(function (button) {
    button.addEventListener("click", function () {
      saveConsent("declined");
    });
  });

  doc.querySelectorAll("[data-cookie-settings]").forEach(function (button) {
    button.addEventListener("click", function () {
      openCookieBanner(true);
    });
  });
})();
