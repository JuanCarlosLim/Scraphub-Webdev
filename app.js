document.addEventListener("DOMContentLoaded", function () {
  var checkboxes = document.querySelectorAll('.tag-option input[type="checkbox"]');
  checkboxes.forEach(function (box) {
    box.addEventListener("change", function () {
      var label = box.parentElement;
      if (box.checked) {
        label.style.backgroundColor = "#7a1c1c";
        label.style.borderColor = "#7a1c1c";
        label.style.color = "#ffffff";
      } else {
        label.style.backgroundColor = "#ffffff";
        label.style.borderColor = "#d4c8c8";
        label.style.color = "#1f1a1a";
      }
    });
  });

  var imageInput = document.getElementById("itemImageInput");
  var previewGrid = document.getElementById("multiPreviewGrid");
  var activeObjectUrls = [];
  var selectedFiles = [];

  function clearPreviewUrls() {
    activeObjectUrls.forEach(function (url) {
      URL.revokeObjectURL(url);
    });
    activeObjectUrls = [];
  }

  function syncInputFiles() {
    if (!imageInput || typeof DataTransfer === "undefined") return;
    var dt = new DataTransfer();
    selectedFiles.forEach(function (file) {
      dt.items.add(file);
    });
    imageInput.files = dt.files;
  }

  function renderPreviews() {
    clearPreviewUrls();
    if (!previewGrid) return;
    previewGrid.innerHTML = "";

    selectedFiles.forEach(function (file, idx) {
      var card = document.createElement("div");
      card.className = "preview-thumb-card";
      card.style.position = "relative";
      card.style.display = "inline-block";

      var objectUrl = URL.createObjectURL(file);
      activeObjectUrls.push(objectUrl);

      var img = document.createElement("img");
      img.src = objectUrl;
      img.alt = "Preview " + (idx + 1);
      img.style.display = "block";

      var removeBtn = document.createElement("button");
      removeBtn.type = "button";
      removeBtn.className = "preview-remove-btn";
      removeBtn.setAttribute("aria-label", "Remove photo " + (idx + 1));
      removeBtn.title = "Remove photo";
      removeBtn.innerHTML = "&times;";
      removeBtn.style.position = "absolute";
      removeBtn.style.top = "6px";
      removeBtn.style.right = "6px";
      removeBtn.style.width = "24px";
      removeBtn.style.height = "24px";
      removeBtn.style.borderRadius = "999px";
      removeBtn.style.border = "none";
      removeBtn.style.backgroundColor = "rgba(31, 26, 26, 0.82)";
      removeBtn.style.color = "#ffffff";
      removeBtn.style.fontSize = "16px";
      removeBtn.style.lineHeight = "1";
      removeBtn.style.cursor = "pointer";
      removeBtn.style.display = "flex";
      removeBtn.style.alignItems = "center";
      removeBtn.style.justifyContent = "center";

      removeBtn.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        selectedFiles.splice(idx, 1);
        syncInputFiles();
        renderPreviews();
      });

      card.appendChild(img);
      card.appendChild(removeBtn);
      previewGrid.appendChild(card);
    });
  }

  if (imageInput && previewGrid) {
    imageInput.addEventListener("change", function () {
      var allowedTypes = ["image/jpeg", "image/png", "image/webp", "image/gif"];
      var incomingFiles = Array.prototype.slice.call(imageInput.files || []);
      var hasInvalid = false;

      incomingFiles.forEach(function (file) {
        if (allowedTypes.indexOf(file.type) === -1) {
          hasInvalid = true;
          return;
        }
        var alreadyAdded = selectedFiles.some(function (existing) {
          return (
            existing.name === file.name &&
            existing.size === file.size &&
            existing.lastModified === file.lastModified
          );
        });
        if (!alreadyAdded) {
          selectedFiles.push(file);
        }
      });

      if (hasInvalid) {
        syncInputFiles();
        renderPreviews();
        window.showConfirmModal({
          title: "Invalid File Type",
          message: "Only JPG, PNG, WEBP, or GIF image files are allowed.",
          confirmText: "Okay",
          buttonClass: "btn-maroon",
          showCancel: false
        });
        return;
      }

      syncInputFiles();
      renderPreviews();
    });
  }

  var mainImg = document.getElementById("detailMainImg");
  var thumbButtons = document.querySelectorAll(".thumb-btn");

  if (mainImg && thumbButtons.length > 0) {
    thumbButtons.forEach(function (btn) {
      btn.addEventListener("click", function () {
        var nextSrc = btn.getAttribute("data-src");
        if (nextSrc) {
          mainImg.src = nextSrc;
        }
        thumbButtons.forEach(function (b) {
          b.classList.remove("is-selected");
        });
        btn.classList.add("is-selected");
      });
    });
  }

  // Profile picture button design & live preview in Account Settings
  var avatarInput = document.getElementById("avatarFileInput");
  var avatarFileName = document.getElementById("avatarFileName");
  var avatarPreview = document.getElementById("settingsAvatarPreview");
  var avatarFallback = document.getElementById("settingsAvatarFallback");

  if (avatarInput) {
    avatarInput.addEventListener("change", function () {
      var file = avatarInput.files && avatarInput.files[0];
      if (!file) {
        if (avatarFileName) avatarFileName.textContent = "No new file chosen";
        return;
      }
      if (avatarFileName) {
        avatarFileName.textContent = file.name;
      }
      if (file.type && file.type.startsWith("image/")) {
        var url = URL.createObjectURL(file);
        if (avatarPreview) {
          avatarPreview.src = url;
        } else if (avatarFallback && avatarFallback.parentElement) {
          var img = document.createElement("img");
          img.src = url;
          img.alt = "Avatar";
          img.className = "profile-avatar-lg";
          img.id = "settingsAvatarPreview";
          avatarFallback.parentElement.replaceChild(img, avatarFallback);
        }
      }
    });
  }

  // Contact Support Modal
  var supportModal = document.getElementById("supportModal");
  var openSupportBtn = document.getElementById("openSupportModalBtn");
  var closeSupportBtn = document.getElementById("closeSupportModalBtn");
  var cancelSupportBtn = document.getElementById("cancelSupportModalBtn");

  if (openSupportBtn && supportModal) {
    openSupportBtn.addEventListener("click", function () {
      supportModal.classList.remove("is-hidden");
    });
  }
  [closeSupportBtn, cancelSupportBtn].forEach(function (btn) {
    if (btn && supportModal) {
      btn.addEventListener("click", function () {
        supportModal.classList.add("is-hidden");
      });
    }
  });
  if (supportModal) {
    supportModal.addEventListener("click", function (e) {
      if (e.target === supportModal) {
        supportModal.classList.add("is-hidden");
      }
    });
  }

  // Themed Are You Sure Confirmation Modal
  var confirmModal = document.getElementById("confirmModal");
  var confirmTitleEl = document.getElementById("confirmModalTitle");
  var confirmMsgEl = document.getElementById("confirmModalMessage");
  var confirmProceedBtn = document.getElementById("proceedConfirmBtn");
  var confirmCancelBtn = document.getElementById("cancelConfirmBtn");
  var confirmCloseBtn = document.getElementById("closeConfirmModalBtn");
  var pendingConfirmAction = null;

  function closeConfirmModal() {
    if (confirmModal) {
      confirmModal.classList.add("is-hidden");
    }
    pendingConfirmAction = null;
  }

  function showConfirmModal(opts) {
    if (!confirmModal) return;
    if (confirmTitleEl) confirmTitleEl.textContent = opts.title || "Are you sure?";
    if (confirmMsgEl) confirmMsgEl.textContent = opts.message || "Are you sure you want to continue?";
    if (confirmProceedBtn) {
      confirmProceedBtn.textContent = opts.confirmText || "Confirm";
      confirmProceedBtn.className = opts.buttonClass || "btn-danger";
    }
    if (confirmCancelBtn) {
      confirmCancelBtn.style.display = opts.showCancel === false ? "none" : "inline-block";
    }
    pendingConfirmAction = typeof opts.onConfirm === "function" ? opts.onConfirm : null;
    confirmModal.classList.remove("is-hidden");
  }

  window.showConfirmModal = showConfirmModal;

  if (confirmCancelBtn) confirmCancelBtn.addEventListener("click", closeConfirmModal);
  if (confirmCloseBtn) confirmCloseBtn.addEventListener("click", closeConfirmModal);
  if (confirmModal) {
    confirmModal.addEventListener("click", function (e) {
      if (e.target === confirmModal) closeConfirmModal();
    });
  }
  if (confirmProceedBtn) {
    confirmProceedBtn.addEventListener("click", function () {
      var cb = pendingConfirmAction;
      closeConfirmModal();
      if (cb) cb();
    });
  }

  document.querySelectorAll("form[data-confirm-message]").forEach(function (form) {
    form.addEventListener("submit", function (e) {
      if (form.dataset.confirmed === "1") {
        form.dataset.confirmed = "";
        return;
      }
      e.preventDefault();
      var submitter = e.submitter;
      showConfirmModal({
        title: form.getAttribute("data-confirm-title") || "Are you sure?",
        message: form.getAttribute("data-confirm-message") || "Are you sure you want to continue?",
        confirmText: form.getAttribute("data-confirm-btn") || "Confirm",
        buttonClass: submitter && submitter.classList.contains("btn-maroon") ? "btn-maroon" : "btn-danger",
        onConfirm: function () {
          form.dataset.confirmed = "1";
          form.submit();
        }
      });
    });
  });
});