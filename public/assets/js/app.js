const privatePages = new Set([
  "DashboardKreator.html",
  "Donasi.html",
  "KonfirmasiDonasi.html",
  "Pengaturan.html",
  "Profil.html",
  "ProsesBerhasil.html",
  "Riwayat.html",
]);
const PROFILE_THEMES = new Set(["ocean", "sunset", "mint", "lavender"]);

const APP_BASE_PATH = new URL("../../", document.currentScript.src).pathname.replace(/\/$/, "");
const API_BASE = APP_BASE_PATH;
const APP_RELATIVE_PATH = window.location.pathname.startsWith(APP_BASE_PATH)
  ? window.location.pathname.slice(APP_BASE_PATH.length) || "/"
  : window.location.pathname;

const money = new Intl.NumberFormat("id-ID", {
  style: "currency",
  currency: "IDR",
  maximumFractionDigits: 0,
});

async function api(path, options = {}) {
  let response;
  try {
    response = await fetch(`${API_BASE}${path}`, {
      credentials: "include",
      ...options,
      headers: {
        ...(options.body ? { "Content-Type": "application/json" } : {}),
        ...options.headers,
      },
    });
  } catch {
    throw new Error(
      "Tidak dapat terhubung ke MiawTip. Pastikan Apache dan MySQL berjalan di XAMPP, lalu buka aplikasi melalui localhost.",
    );
  }
  if (!response.headers.get("content-type")?.includes("application/json")) {
    throw new Error(
      `API untuk ${path} tidak tersedia. Pastikan proyek dibuka melalui Apache XAMPP.`,
    );
  }
  const result = await response.json();
  if (!response.ok) {
    const error = new Error(result.error || "Permintaan tidak dapat diproses.");
    error.status = response.status;
    throw error;
  }
  return result;
}

function publicProfileUrl(username) {
  const encoded = encodeURIComponent(username);
  return `${APP_BASE_PATH}/PublicProfile.html?username=${encoded}`;
}

function initializeNavigationIndicator() {
  const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  document.querySelectorAll(".login-nav").forEach((nav) => {
    const links = [...nav.querySelectorAll("a")];
    if (links.length === 0 || nav.dataset.indicatorReady) return;

    nav.dataset.indicatorReady = "true";
    const indicator = document.createElement("span");
    indicator.className = "login-nav-indicator";
    indicator.setAttribute("aria-hidden", "true");
    nav.prepend(indicator);

    const currentPath = window.location.pathname;
    const selectedLink =
      links.find((link) => new URL(link.href).pathname === currentPath) ||
      (currentPath === "/" || currentPath.endsWith("/index.html")
        ? links.find((link) => new URL(link.href).pathname.endsWith("/Login.html"))
        : null);
    if (selectedLink) selectedLink.setAttribute("aria-current", "page");

    let hoveredLink = null;
    let focusedLink = null;

    function moveIndicator(link) {
      if (!link) {
        indicator.classList.remove("is-visible");
        return;
      }

      const navBounds = nav.getBoundingClientRect();
      const linkBounds = link.getBoundingClientRect();
      indicator.style.setProperty("--nav-indicator-x", `${linkBounds.left - navBounds.left}px`);
      indicator.style.setProperty("--nav-indicator-y", `${linkBounds.top - navBounds.top}px`);
      indicator.style.setProperty("--nav-indicator-width", `${linkBounds.width}px`);
      indicator.style.setProperty("--nav-indicator-height", `${linkBounds.height}px`);
      indicator.classList.add("is-visible");
    }

    function restoreIndicator() {
      moveIndicator(hoveredLink || focusedLink || selectedLink);
    }

    links.forEach((link) => {
      link.addEventListener("pointerenter", () => {
        hoveredLink = link;
        restoreIndicator();
      });
      link.addEventListener("focus", () => {
        focusedLink = link;
        restoreIndicator();
      });
      link.addEventListener("blur", () => {
        focusedLink = null;
        restoreIndicator();
      });
      link.addEventListener("click", (event) => {
        if (
          reduceMotion ||
          event.defaultPrevented ||
          event.button !== 0 ||
          event.metaKey ||
          event.ctrlKey ||
          event.shiftKey ||
          event.altKey ||
          link.target === "_blank" ||
          new URL(link.href).origin !== window.location.origin
        ) {
          return;
        }

        event.preventDefault();
        hoveredLink = link;
        restoreIndicator();
        window.setTimeout(() => window.location.assign(link.href), 220);
      });
    });

    nav.addEventListener("pointerleave", () => {
      hoveredLink = null;
      restoreIndicator();
    });

    window.addEventListener("resize", restoreIndicator);
    restoreIndicator();
  });
}

function showMessage(element, message, isError = true) {
  if (!element) return;
  element.textContent = message;
  element.classList.toggle("is-error", isError);
}

//bootsrap js
function showToast(message, variant = "success") {
  const Toast = window.bootstrap?.Toast;
  if (!Toast) {
    console.error("Bootstrap Toast is unavailable; using the inline message instead.");
    return false;
  }

  let container = document.querySelector("#app-toast-container");
  if (!container) {
    container = document.createElement("div");
    container.id = "app-toast-container";
    container.className = "toast-container position-fixed top-0 end-0 p-3";
    document.body.append(container);
  }

  const toast = document.createElement("div");
  toast.className = `toast text-bg-${variant} border-0`;
  toast.setAttribute("role", variant === "danger" ? "alert" : "status");
  toast.setAttribute("aria-live", variant === "danger" ? "assertive" : "polite");
  toast.setAttribute("aria-atomic", "true");

  const row = document.createElement("div");
  row.className = "d-flex";
  const body = document.createElement("div");
  body.className = "toast-body";
  body.textContent = message;
  const closeButton = document.createElement("button");
  closeButton.type = "button";
  closeButton.className = "btn-close btn-close-white me-2 m-auto";
  closeButton.setAttribute("data-bs-dismiss", "toast");
  closeButton.setAttribute("aria-label", "Tutup");
  row.append(body, closeButton);
  toast.append(row);
  container.append(toast);
//bootsrap js


  const toastInstance = Toast.getOrCreateInstance(toast, { delay: 5000 });
  toast.addEventListener("hidden.bs.toast", () => {
    toastInstance.dispose();
    toast.remove();
    if (container.childElementCount === 0) container.remove();
  }, { once: true });
  toastInstance.show();
  return true;
}

function showToastMessage(element, message, variant = "success") {
  if (showToast(message, variant)) {
    showMessage(element, "", false);
  } else {
    showMessage(element, message, variant === "danger");
  }
}

async function copyText(text) {
  if (navigator.clipboard?.writeText) {
    await navigator.clipboard.writeText(text);
    return;
  }
  const field = document.createElement("textarea");
  field.value = text;
  field.setAttribute("readonly", "");
  field.style.position = "fixed";
  field.style.opacity = "0";
  document.body.append(field);
  field.select();
  const copied = document.execCommand("copy");
  field.remove();
  if (!copied) throw new Error("Browser tidak mengizinkan penyalinan teks.");
}

function safeNextPage() {
  const requested = new URLSearchParams(window.location.search).get("next");
  return requested && privatePages.has(requested)
    ? `${APP_BASE_PATH}/${requested}`
    : `${APP_BASE_PATH}/DashboardKreator.html`;
}

function formatDate(value) {
  return new Intl.DateTimeFormat("id-ID", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(new Date(value));
}

function paymentStatusLabel(status) {
  if (status === "confirmed_demo") return "Selesai (simulasi)";
  if (status === "cancelled") return "Dibatalkan";
  return "Menunggu pembayaran (simulasi)";
}

function updateGoalProgress(progress, caption, total, goal) {
  if (!progress) return;
  if (!goal) {
    progress.hidden = true;
    if (caption) caption.textContent = "Kreator belum menetapkan target dukungan.";
    return;
  }
  progress.hidden = false;
  progress.max = goal;
  progress.value = Math.min(total, goal);
  if (caption) {
    const percentage = Math.min(100, Math.round((total / goal) * 100));
    caption.textContent = `${money.format(total)} dari ${money.format(goal)} (${percentage}%)`;
  }
}

function appendCell(row, value) {
  const cell = document.createElement("td");
  cell.textContent = value;
  row.append(cell);
}

function appendPaymentStatus(row, status) {
  const cell = document.createElement("td");
  const badge = document.createElement("span");
  badge.className = "payment-status";
  if (status === "confirmed_demo") badge.classList.add("is-confirmed");
  badge.textContent = paymentStatusLabel(status);
  cell.append(badge);
  row.append(cell);
}

function emptyRow(body, columns, message) {
  const row = document.createElement("tr");
  const cell = document.createElement("td");
  cell.colSpan = columns;
  cell.className = "empty-state";
  cell.textContent = message;
  row.append(cell);
  body.replaceChildren(row);
}

function addLogout(user) {
  const nav = document.querySelector(".login-nav");
  if (!nav || nav.querySelector("[data-logout]")) return;

  const logout = document.createElement("button");
  logout.type = "button";
  logout.className = "logout-button";
  logout.dataset.logout = "";
  logout.textContent = "Keluar";
  logout.setAttribute("aria-label", `Keluar dari akun ${user.username}`);
  logout.addEventListener("click", async () => {
    logout.disabled = true;
    try {
      await api("/api/session", { method: "DELETE" });
      window.location.assign(`${APP_BASE_PATH}/index.html`);
    } catch (error) {
      logout.disabled = false;
      if (!showToast(error.message, "danger")) window.alert(error.message);
    }
  });
  nav.append(logout);
}

async function initializeLogin() {
  const form = document.querySelector(".login-form");
  const message = document.querySelector("#auth-message");
  if (!form) return;

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const data = new FormData(form);
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    showMessage(message, "", false);
    try {
      await api("/api/login", {
        method: "POST",
        body: JSON.stringify({
          email: data.get("email"),
          password: data.get("password"),
          remember: data.has("remember"),
        }),
      });
      window.location.assign(safeNextPage());
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });
}

async function initializeRegister() {
  const form = document.querySelector(".register-form");
  const message = document.querySelector("#auth-message");
  if (!form) return;

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const data = new FormData(form);
    if (data.get("password") !== data.get("passwordConfirmation")) {
      showMessage(message, "Konfirmasi kata sandi tidak cocok.");
      return;
    }
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    showMessage(message, "", false);
    try {
      await api("/api/register", {
        method: "POST",
        body: JSON.stringify({
          fullName: data.get("fullName"),
          username: data.get("username"),
          email: data.get("email"),
          password: data.get("password"),
          passwordConfirmation: data.get("passwordConfirmation"),
        }),
      });
      window.location.assign(`${APP_BASE_PATH}/DashboardKreator.html`);
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });
}

async function initializeProfile() {
  const form = document.querySelector("#profile-form");
  if (!form) return;

  const message = document.querySelector("#profile-success");
  const name = form.elements.fullName;
  const username = form.elements.username;
  const bio = form.elements.bio;
  const result = await api("/api/profile");
  name.value = result.profile.fullName;
  username.value = result.profile.username;
  bio.value = result.profile.bio;
  const profileLink = document.querySelector('[data-profile="username"]');
  if (profileLink) profileLink.textContent = result.profile.username;
  const publicProfileLink = document.querySelector("#public-profile-link");
  if (publicProfileLink) {
    publicProfileLink.href = publicProfileUrl(result.profile.username);
  }

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      const saved = await api("/api/profile", {
        method: "PATCH",
        body: JSON.stringify({
          fullName: name.value,
          username: username.value,
          bio: bio.value,
        }),
      });
      name.value = saved.profile.fullName;
      username.value = saved.profile.username;
      bio.value = saved.profile.bio;
      if (profileLink) profileLink.textContent = saved.profile.username;
      showToastMessage(message, "Profil berhasil disimpan.");
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });
}

async function initializeSettings() {
  const form = document.querySelector("#settings-form");
  if (!form) return;

  const message = document.querySelector("#settings-success");
  const result = await api("/api/settings");
  form.elements.notifications.checked = result.settings.notifications;
  form.elements.bank.value = result.settings.bank;
  form.elements.accountName.value = result.settings.accountName;
  form.elements.accountNumber.value = result.settings.accountNumber;
  form.elements.goalAmount.value = result.settings.goalAmount;
  form.elements.theme.value = result.settings.theme;

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    try {
      await api("/api/settings", {
        method: "PATCH",
        body: JSON.stringify({
          notifications: form.elements.notifications.checked,
          bank: form.elements.bank.value,
          accountName: form.elements.accountName.value,
          accountNumber: form.elements.accountNumber.value,
          goalAmount: Number(form.elements.goalAmount.value),
          theme: form.elements.theme.value,
        }),
      });
      showToastMessage(message, "Pengaturan berhasil disimpan.");
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });

  await initializeGoalManager();

  const passwordForm = document.querySelector("#password-form");
  const passwordMessage = document.querySelector("#password-success");
  passwordForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = passwordForm.querySelector('button[type="submit"]');
    const data = new FormData(passwordForm);
    if (data.get("newPassword") !== data.get("passwordConfirmation")) {
      showMessage(passwordMessage, "Konfirmasi password baru tidak cocok.");
      return;
    }
    button.disabled = true;
    showMessage(passwordMessage, "", false);
    try {
      await api("/api/password", {
        method: "PATCH",
        body: JSON.stringify({
          currentPassword: data.get("currentPassword"),
          newPassword: data.get("newPassword"),
          passwordConfirmation: data.get("passwordConfirmation"),
        }),
      });
      passwordForm.reset();
      showToastMessage(passwordMessage, "Password berhasil diganti.");
    } catch (error) {
      showMessage(passwordMessage, error.message);
    } finally {
      button.disabled = false;
    }
  });
}

async function initializeGoalManager() {
  const form = document.querySelector("#goal-form");
  const list = document.querySelector("#creator-goals");
  if (!form || !list) return;

  const message = document.querySelector("#goal-success");
  const submitButton = document.querySelector("#goal-submit");
  const cancelButton = document.querySelector("#goal-cancel-edit");
  const deleteModalElement = document.querySelector("#delete-goal-modal");
  const deleteModalName = document.querySelector("#delete-goal-name");
  const deleteModal = window.bootstrap?.Modal && deleteModalElement
    ? window.bootstrap.Modal.getOrCreateInstance(deleteModalElement)
    : null;
  const confirmDeleteButton = document.querySelector("#confirm-delete-goal");
  const titleField = form.elements.title;
  const amountField = form.elements.amount;
  const idField = form.elements.goalId;
  let goalCount = 0;
  let pendingDeleteGoal = null;
  let deleteModalTrigger = null;

  if (deleteModalElement) {
    deleteModalElement.addEventListener("hidden.bs.modal", () => {
      pendingDeleteGoal = null;
      const trigger = deleteModalTrigger;
      deleteModalTrigger = null;
      if (trigger?.isConnected) {
        trigger.focus();
      } else {
        submitButton.focus();
      }
    });
  }

  if (confirmDeleteButton) {
    confirmDeleteButton.addEventListener("click", async () => {
      if (!pendingDeleteGoal || !deleteModal) return;
      const goal = pendingDeleteGoal;
      confirmDeleteButton.disabled = true;
      try {
        await api(`/api/goals/${goal.id}`, { method: "DELETE" });
        deleteModal.hide();
        showToastMessage(message, "Target berhasil dihapus.");
        await renderGoals();
      } catch (error) {
        showToastMessage(message, error.message, "danger");
      } finally {
        confirmDeleteButton.disabled = false;
      }
    });
  }

  async function renderGoals() {
    const result = await api("/api/goals");
    goalCount = result.goals.length;
    list.replaceChildren();
    if (result.goals.length === 0) {
      const empty = document.createElement("li");
      empty.className = "empty-state";
      empty.textContent = "Belum ada target bertahap.";
      list.append(empty);
    }

    result.goals.forEach((goal) => {
      const item = document.createElement("li");
      item.className = "creator-goal-item";
      const details = document.createElement("div");
      const heading = document.createElement("strong");
      heading.textContent = goal.title;
      const progress = document.createElement("progress");
      progress.max = goal.amount;
      progress.value = Math.min(goal.received, goal.amount);
      progress.setAttribute(
        "aria-label",
        `Progres ${goal.title}: ${money.format(goal.received)} dari ${money.format(goal.amount)}`,
      );
      const caption = document.createElement("span");
      const percentage = Math.min(
        100,
        Math.round((goal.received / goal.amount) * 100),
      );
      caption.textContent = `${money.format(goal.received)} dari ${money.format(goal.amount)} (${percentage}%)`;
      details.append(heading, progress, caption);

      const actions = document.createElement("div");
      actions.className = "goal-actions";
      const edit = document.createElement("button");
      edit.type = "button";
      edit.className = "secondary-action";
      edit.textContent = "Edit";
      edit.setAttribute("aria-label", `Edit target ${goal.title}`);
      edit.addEventListener("click", () => {
        idField.value = goal.id;
        titleField.value = goal.title;
        amountField.value = goal.amount;
        submitButton.textContent = "Simpan perubahan";
        cancelButton.hidden = false;
        titleField.focus();
      });

      const remove = document.createElement("button");
      remove.type = "button";
      remove.className = "visibility-toggle";
      remove.textContent = "Hapus";
      remove.setAttribute("aria-label", `Hapus target ${goal.title}`);
      remove.addEventListener("click", () => {
        if (!deleteModal || !deleteModalName) {
          showMessage(message, "Komponen Bootstrap Modal tidak tersedia. Muat ulang halaman.");
          return;
        }
        pendingDeleteGoal = goal;
        deleteModalTrigger = remove;
        deleteModalName.textContent = goal.title;
        deleteModal.show();
      });
      actions.append(edit, remove);
      item.append(details, actions);
      list.append(item);
    });

    submitButton.disabled = result.goals.length >= 5 && !idField.value;
    if (result.goals.length >= 5 && !idField.value) {
      showMessage(message, "Maksimal 5 target. Hapus satu target untuk menambah lagi.");
    }
  }

  function resetGoalEditor() {
    form.reset();
    idField.value = "";
    submitButton.textContent = "Tambah target";
    cancelButton.hidden = true;
    showMessage(message, "", false);
    submitButton.disabled = false;
  }

  cancelButton.addEventListener("click", resetGoalEditor);
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const id = idField.value;
    submitButton.disabled = true;
    try {
      await api(id ? `/api/goals/${id}` : "/api/goals", {
        method: id ? "PATCH" : "POST",
        body: JSON.stringify({
          title: titleField.value,
          amount: Number(amountField.value),
        }),
      });
      resetGoalEditor();
      showToastMessage(message, id ? "Target berhasil diperbarui." : "Target berhasil ditambahkan.");
      await renderGoals();
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      submitButton.disabled = goalCount >= 5 && !idField.value;
    }
  });

  await renderGoals();
}

function initializeDonationForm() {
  const form = document.querySelector("#donation-form");
  if (!form) return null;

  const creatorName = document.querySelector("[data-creator-name]");
  const message = document.querySelector("#donation-message");
  const amount = form.elements.amount;
  const query = new URLSearchParams(window.location.search);
  ["supporter", "amount", "message"].forEach((field) => {
    const value = query.get(field);
    if (value !== null) form.elements[field].value = value;
  });
  const selectedPayment = [...form.querySelectorAll('input[name="payment"]')].find(
    (option) => option.value === query.get("payment"),
  );
  if (selectedPayment) selectedPayment.checked = true;

  form.querySelectorAll("[data-amount]").forEach((button) => {
    button.addEventListener("click", () => {
      amount.value = button.dataset.amount;
      amount.focus();
    });
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    showMessage(message, "", false);
    try {
      const result = await api("/api/donations", {
        method: "POST",
        body: JSON.stringify({
          supporter: form.elements.supporter.value,
          amount: Number(amount.value),
          message: form.elements.message.value,
          payment: form.elements.payment.value,
        }),
      });
      window.location.assign(
        `${APP_BASE_PATH}/KonfirmasiDonasi.html?id=${result.id}&token=${encodeURIComponent(result.token)}`,
      );
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });

  return (user) => {
    if (creatorName) creatorName.textContent = user.fullName;
  };
}

async function initializePublicProfile() {
  const profilePath = APP_RELATIVE_PATH.match(
    /^\/u\/([A-Za-z0-9_]{3,30})\/?$/,
  );
  const username =
    new URLSearchParams(window.location.search).get("username") ||
    profilePath?.[1];
  if (!username) {
    window.location.replace(`${APP_BASE_PATH}/index.html`);
    return;
  }
  const result = await api(`/api/public/profiles/${encodeURIComponent(username)}`);
  const profile = result.profile;
  document.querySelector(".public-profile-card").dataset.theme =
    PROFILE_THEMES.has(profile.theme) ? profile.theme : "ocean";
  document.title = `${profile.fullName} - MiawTip.co`;
  document.querySelector("#public-creator-name").textContent = profile.fullName;
  document.querySelector("#public-creator-username").textContent = `@${profile.username}`;
  document.querySelector("#public-creator-bio").textContent =
    profile.bio || "Kreator ini belum menambahkan bio.";
  document.querySelector("#public-goal-total").textContent =
    `${money.format(profile.total)} terkumpul`;
  updateGoalProgress(
    document.querySelector("#public-goal-progress"),
    document.querySelector("#public-goal-caption"),
    profile.total,
    profile.goalAmount,
  );

  const goalsList = document.querySelector("#public-goals");
  const goalField = document.querySelector("#goal-selection-field");
  const goalSelect = document.querySelector("#public-goal");
  goalsList.replaceChildren();
  if (profile.goals.length === 0) {
    const empty = document.createElement("li");
    empty.className = "empty-state";
    empty.textContent = "Kreator belum membuat target bertahap.";
    goalsList.append(empty);
    goalField.hidden = true;
  } else {
    goalField.hidden = false;
    goalSelect.replaceChildren(new Option("Dukungan umum", ""));
    profile.goals.forEach((goal) => {
      const item = document.createElement("li");
      item.className = "public-goal-item";
      const heading = document.createElement("strong");
      heading.textContent = goal.title;
      const caption = document.createElement("span");
      const percentage = Math.min(
        100,
        Math.round((goal.received / goal.amount) * 100),
      );
      caption.textContent = `${money.format(goal.received)} dari ${money.format(goal.amount)} (${percentage}%)`;
      const progress = document.createElement("progress");
      progress.max = goal.amount;
      progress.value = Math.min(goal.received, goal.amount);
      progress.setAttribute("aria-label", `Progres target ${goal.title}: ${percentage}%`);
      item.append(heading, progress, caption);
      goalsList.append(item);
      goalSelect.add(new Option(`${goal.title} - ${money.format(goal.amount)}`, goal.id));
    });
  }

  const messages = document.querySelector("#public-supporter-messages");
  const count = document.querySelector("#public-message-count");
  count.textContent = `${profile.messages.length} pesan`;
  if (profile.messages.length === 0) {
    const item = document.createElement("li");
    item.className = "empty-state";
    item.textContent = "Belum ada pesan dukungan.";
    messages.replaceChildren(item);
  } else {
    messages.replaceChildren();
    profile.messages.forEach((entry) => {
      const item = document.createElement("li");
      const supporter = document.createElement("strong");
      supporter.textContent = entry.supporter;
      const badges = document.createElement("span");
      badges.className = "supporter-badges";
      entry.badges.forEach((badge) => {
        const label = document.createElement("span");
        label.className = "supporter-badge";
        label.textContent = badge;
        badges.append(label);
      });
      const text = document.createElement("p");
      text.textContent = entry.message;
      const date = document.createElement("time");
      date.dateTime = entry.created_at;
      date.textContent = formatDate(entry.created_at);
      item.append(supporter, badges, text, date);
      messages.append(item);
    });
  }

  const form = document.querySelector("#public-donation-form");
  const message = document.querySelector("#public-donation-message");
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    const button = form.querySelector('button[type="submit"]');
    const data = new FormData(form);
    button.disabled = true;
    showMessage(message, "", false);
    try {
      const donation = await api(
        `/api/public/profiles/${encodeURIComponent(profile.username)}/donations`,
        {
          method: "POST",
          body: JSON.stringify({
            supporter: data.get("supporter"),
            amount: Number(data.get("amount")),
            message: data.get("message"),
            payment: data.get("payment"),
            goalId: data.get("goalId") ? Number(data.get("goalId")) : null,
          }),
        },
      );
      window.location.assign(
        `${APP_BASE_PATH}/KonfirmasiDonasi.html?id=${donation.id}&token=${encodeURIComponent(donation.token)}`,
      );
    } catch (error) {
      showMessage(message, error.message);
    } finally {
      button.disabled = false;
    }
  });
}

async function initializeConfirmation() {
  const button = document.querySelector("#confirm-donation");
  if (!button) return;

  const message = document.querySelector("#confirmation-message");
  const params = new URLSearchParams(window.location.search);
  const donationId = params.get("id");
  const token = params.get("token");
  if (!/^[0-9]+$/.test(donationId || "")) {
    showMessage(message, "Data donasi tidak ditemukan.");
    button.disabled = true;
    return;
  }
  if (!token) {
    showMessage(message, "Tautan pembayaran tidak lengkap.");
    button.disabled = true;
    return;
  }

  try {
    const result = await api(
      `/api/public/donations/${donationId}?token=${encodeURIComponent(token)}`,
    );
    if (result.donation.payment_status !== "pending_payment") {
      window.location.replace(
        `${APP_BASE_PATH}/ProsesBerhasil.html?id=${donationId}&token=${encodeURIComponent(token)}`,
      );
      return;
    }
    document.querySelector("#confirmation-intro").textContent =
      `Dukungan dari ${result.donation.supporter} untuk ${result.donation.creator_name}`;
    document.querySelector("[data-donation-amount]").textContent =
      money.format(result.donation.amount);
  } catch (error) {
    showMessage(message, error.message);
    button.disabled = true;
    return;
  }

  button.addEventListener("click", async () => {
    button.disabled = true;
    try {
      await api(`/api/public/donations/${donationId}/simulate-payment`, {
        method: "POST",
        body: JSON.stringify({ token }),
      });
      window.location.assign(
        `${APP_BASE_PATH}/ProsesBerhasil.html?id=${donationId}&token=${encodeURIComponent(token)}`,
      );
    } catch (error) {
      showMessage(message, error.message);
      button.disabled = false;
    }
  });
}

async function initializeSuccess() {
  const amount = document.querySelector('[data-success="amount"]');
  if (!amount) return;

  const creator = document.querySelector('[data-success="creator"]');
  const description = document.querySelector("#payment-result-description");
  const title = document.querySelector("#payment-result-title");
  const card = document.querySelector("#appreciation-card");
  const shareButton = document.querySelector("#share-appreciation-card");
  const shareStatus = document.querySelector("#appreciation-share-status");
  const params = new URLSearchParams(window.location.search);
  const donationId = params.get("id");
  const token = params.get("token");
  if (!/^[0-9]+$/.test(donationId || "")) {
    amount.textContent = "Detail donasi tidak ditemukan.";
    return;
  }
  if (!token) {
    amount.textContent = "Tautan pembayaran tidak lengkap.";
    return;
  }

  try {
    const result = await api(
      `/api/public/donations/${donationId}?token=${encodeURIComponent(token)}`,
    );
    creator.textContent = result.donation.creator_name;
    amount.textContent = money.format(result.donation.amount);
    if (result.donation.payment_status === "confirmed_demo") {
      title.textContent = "Pembayaran demo selesai";
      description.textContent = "Dukungan dicatat sebagai transaksi simulasi.";
      card.hidden = false;
      shareButton.disabled = false;
      shareButton.addEventListener("click", async () => {
        shareButton.disabled = true;
        const shareUrl = new URL(
          publicProfileUrl(result.donation.creator_username),
          window.location.origin,
        ).href;
        const text =
          `Saya mendukung ${result.donation.creator_name} di MiawTip.co dengan ${money.format(result.donation.amount)} (simulasi).`;
        try {
          if (navigator.share) {
            await navigator.share({
              title: "Kartu apresiasi MiawTip.co",
              text,
              url: shareUrl,
            });
            showToastMessage(shareStatus, "Kartu apresiasi siap dibagikan.");
          } else {
            await copyText(`${text}\n${shareUrl}`);
            showToastMessage(shareStatus, "Kartu apresiasi dan tautan profil berhasil disalin.");
          }
        } catch (error) {
          if (error.name !== "AbortError") {
            showMessage(shareStatus, error.message || "Kartu tidak dapat dibagikan.");
          }
        } finally {
          shareButton.disabled = false;
        }
      });
    } else {
      title.textContent = "Menunggu pembayaran demo";
      description.textContent = "Transaksi belum selesai dan belum masuk total dukungan.";
      shareButton.disabled = true;
      showMessage(shareStatus, "Kartu apresiasi tersedia setelah pembayaran demo selesai.", false);
    }
  } catch (error) {
    amount.textContent = error.message;
  }
}

async function initializeHistory() {
  const body = document.querySelector("#full-history");
  if (!body) return;

  const count = document.querySelector("#history-count");
  const result = await api("/api/donations");
  count.textContent = `${result.donations.length} donasi`;
  if (result.donations.length === 0) {
    emptyRow(body, 7, "Belum ada riwayat donasi.");
    return;
  }
  body.replaceChildren();
  result.donations.forEach((donation) => {
    const row = document.createElement("tr");
    appendCell(row, donation.supporter);
    appendCell(row, donation.message || "-");
    appendCell(row, donation.payment);
    appendCell(row, formatDate(donation.created_at));
    appendCell(row, money.format(donation.amount));
    appendPaymentStatus(row, donation.payment_status);
    const visibilityCell = document.createElement("td");
    if (!donation.message) {
      visibilityCell.textContent = "-";
    } else {
      const toggle = document.createElement("button");
      toggle.type = "button";
      toggle.className = "visibility-toggle";
      toggle.textContent = donation.message_public ? "Sembunyikan" : "Tampilkan";
      toggle.setAttribute(
        "aria-label",
        `${donation.message_public ? "Sembunyikan" : "Tampilkan"} pesan dari ${donation.supporter}`,
      );
      toggle.addEventListener("click", async () => {
        toggle.disabled = true;
        try {
          const result = await api(
            `/api/donations/${donation.id}/message-visibility`,
            {
              method: "PATCH",
              body: JSON.stringify({ visible: !donation.message_public }),
            },
          );
          donation.message_public = result.visible;
          toggle.textContent = result.visible ? "Sembunyikan" : "Tampilkan";
          toggle.setAttribute(
            "aria-label",
            `${result.visible ? "Sembunyikan" : "Tampilkan"} pesan dari ${donation.supporter}`,
          );
        } catch (error) {
          if (!showToast(error.message, "danger")) window.alert(error.message);
        } finally {
          toggle.disabled = false;
        }
      });
      visibilityCell.append(toggle);
    }
    row.append(visibilityCell);
    body.append(row);
  });
}

async function initializeDashboard() {
  const result = await api("/api/dashboard");
  const summary = result.summary;
  document.querySelector('[data-dashboard="total"]').textContent =
    money.format(summary.total);
  document.querySelector('[data-dashboard="count"]').textContent =
    `${summary.count} dukungan`;
  document.querySelector('[data-dashboard="average"]').textContent =
    money.format(summary.average);
  document.querySelector('[data-dashboard="top"]').textContent =
    summary.top?.supporter || "Belum ada";
  document.querySelector('[data-dashboard="top-total"]').textContent =
    summary.top ? money.format(summary.top.total) : "Belum ada dukungan";
  document.querySelector('[data-dashboard="goal-total"]').textContent =
    summary.goalAmount ? money.format(summary.goalAmount) : "Target belum diatur";
  const publicProfileLink = document.querySelector("#public-profile-link");
  if (publicProfileLink) {
    publicProfileLink.href = publicProfileUrl(summary.username);
  }
  const copyProfileButton = document.querySelector("#copy-profile-link");
  const profileLinkStatus = document.querySelector("#profile-link-status");
  if (copyProfileButton && publicProfileLink) {
    copyProfileButton.addEventListener("click", async () => {
      try {
        await copyText(new URL(publicProfileLink.href, window.location.origin).href);
        profileLinkStatus.textContent = "Tautan profil berhasil disalin.";
      } catch (error) {
        profileLinkStatus.textContent = error.message;
      }
    });
  }
  updateGoalProgress(
    document.querySelector("#dashboard-goal-progress"),
    document.querySelector('[data-dashboard="goal-progress"]'),
    summary.total,
    summary.goalAmount,
  );

  const history = document.querySelector("#dashboard-history");
  if (result.recent.length === 0) {
    emptyRow(history, 5, "Belum ada dukungan.");
  } else {
    history.replaceChildren();
    result.recent.forEach((donation) => {
      const row = document.createElement("tr");
      appendCell(row, donation.supporter);
      appendCell(row, donation.message || "-");
      appendCell(row, formatDate(donation.created_at));
      appendCell(row, money.format(donation.amount));
      appendPaymentStatus(row, donation.payment_status);
      history.append(row);
    });
  }

  const topList = document.querySelector("#top-supporters");
  if (!summary.top) {
    const item = document.createElement("li");
    item.className = "empty-state";
    item.textContent = "Belum ada supporter.";
    topList.replaceChildren(item);
  } else {
    const item = document.createElement("li");
    const name = document.createElement("strong");
    name.textContent = summary.top.supporter;
    const total = document.createElement("span");
    total.textContent = money.format(summary.top.total);
    const badges = document.createElement("span");
    badges.className = "supporter-badges";
    summary.top.badges.forEach((badge) => {
      const label = document.createElement("span");
      label.className = "supporter-badge";
      label.textContent = badge;
      badges.append(label);
    });
    item.append(name, badges, total);
    topList.replaceChildren(item);
  }
}

async function initializePrivatePage(user) {
  addLogout(user);
  const pathname = APP_RELATIVE_PATH.split("/").pop();
  if (pathname === "DashboardKreator.html") await initializeDashboard();
  if (pathname === "Pengaturan.html") await initializeSettings();
  if (pathname === "Profil.html") await initializeProfile();
  if (pathname === "Riwayat.html") await initializeHistory();
}

async function main() {
  initializeNavigationIndicator();
  initializeLogin();
  initializeRegister();
  const pathname = APP_RELATIVE_PATH.split("/").pop() || "index.html";
  if (pathname === "Login.html" || pathname === "Register.html") return;
  if (
    pathname === "PublicProfile.html" ||
    /^\/u\/[A-Za-z0-9_]{3,30}\/?$/.test(APP_RELATIVE_PATH)
  ) {
    await initializePublicProfile();
    return;
  }
  if (pathname === "KonfirmasiDonasi.html") {
    await initializeConfirmation();
    return;
  }
  if (pathname === "ProsesBerhasil.html") {
    await initializeSuccess();
    return;
  }

  if (!privatePages.has(pathname)) return;
  const setDonationCreator = pathname === "Donasi.html"
    ? initializeDonationForm()
    : null;
  const { user } = await api("/api/me");
  if (setDonationCreator) {
    addLogout(user);
    setDonationCreator(user);
  } else {
    await initializePrivatePage(user);
  }
}

main().catch((error) => {
  const pathname = APP_RELATIVE_PATH.split("/").pop() || "index.html";
  if (error.status === 401 && privatePages.has(pathname)) {
    window.location.assign(
      `${APP_BASE_PATH}/Login.html?next=${encodeURIComponent(pathname)}`,
    );
    return;
  }
  if (error.status === 401) return;
  console.error(error);
  const message = document.querySelector("#auth-message");
  if (message) {
    showMessage(message, `${error.message} Pastikan server MiawTip sedang berjalan.`);
    return;
  }
  const status = document.querySelector("#profile-success, #settings-success");
  if (status) {
    showMessage(status, error.message);
    return;
  }
  const pageMessage = document.querySelector(
    "#donation-message, #public-profile-error",
  );
  if (pageMessage) showMessage(pageMessage, error.message);
});
