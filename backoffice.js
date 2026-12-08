"use strict";

const adminStatus = document.querySelector("#admin-status");
const authScreen = document.querySelector("#auth-screen");
const editor = document.querySelector("#editor");
const loginForm = document.querySelector("#login-form");
const setupForm = document.querySelector("#setup-form");
const authDescription = document.querySelector("#auth-description");
const saveButton = document.querySelector("#save-button");
const saveTime = document.querySelector("#save-time");
let csrfToken = "";
let siteContent = null;
let generalInfoValid = true;
let generalInfoEditor = null;
let selectedInstitutionId = "";
let selectedProgramId = "";
let selectedBudgetCity = "";

const siteFieldLabels = {
  siteTitle: "Browser page title",
  brandName: "Site name",
  agencyName: "Agency name",
  heroEyebrow: "Homepage eyebrow",
  heroTitle: "Homepage headline",
  heroDescription: "Homepage introduction",
  heroNote: "Homepage disclaimer",
  admissionsOverview: "Admissions overview",
  livingOverview: "Living-cost overview",
  budgetSource: "Cost source and currency note",
  housingNote: "Housing guidance",
  arrivalOverview: "Arrival guidance introduction",
  lifeOverview: "Life in Serbia introduction",
  communityOverview: "International communities introduction",
  benefitsOverview: "Benefits of studying introduction",
  agencyOverview: "Agency information introduction",
  agencyRole: "Agency role and authorization disclosure",
  agencyIntake: "Admissions responsibility disclosure",
  agencyFees: "Fees and refunds disclosure",
  agencyFeesNext: "Agency payment guidance",
  agencyPrivacy: "Website privacy and application data",
  agencyLegal: "Agency legal and data-controller disclosure",
  agencySources: "Information sources and review date",
  agencyContact: "Contact-link and testimonial disclosure",
  closingTitle: "Closing headline",
  closingText: "Closing paragraph",
  footerTagline: "Footer tagline",
  footerNote: "Footer disclosure"
};

function showStatus(message, isError) {
  adminStatus.textContent = message;
  adminStatus.hidden = false;
  adminStatus.classList.toggle("is-error", Boolean(isError));
}

function makeLabel(labelText, input) {
  const label = document.createElement("label");
  label.append(document.createTextNode(labelText), input);
  return label;
}

function makeTextField(value, large, onChange, inputName) {
  const control = large ? document.createElement("textarea") : document.createElement("input");
  if (large) {
    control.rows = 4;
  } else {
    control.type = "text";
  }
  control.value = typeof value === "string" ? value : "";
  control.name = inputName;
  control.addEventListener("input", () => onChange(control.value));
  return control;
}

function makeVisibilityField(value, onChange) {
  const label = document.createElement("label");
  label.className = "visibility-field";
  const checkbox = document.createElement("input");
  checkbox.type = "checkbox";
  checkbox.checked = value !== false;
  checkbox.addEventListener("change", () => onChange(checkbox.checked));
  label.append(checkbox, document.createTextNode("Visible on the public site"));
  return label;
}

function prettyLabel(key) {
  return key.replace(/([A-Z])/g, " $1").replace(/^./, (letter) => letter.toUpperCase());
}

function renderSiteFields() {
  const host = document.querySelector("#site-fields");
  host.replaceChildren();
  Object.entries(siteContent.siteInfo).forEach(([key, value]) => {
    const control = makeTextField(value, String(value).length > 100, (nextValue) => {
      siteContent.siteInfo[key] = nextValue;
    }, key);
    host.append(makeLabel(siteFieldLabels[key] || prettyLabel(key), control));
  });

  const generalHost = document.querySelector("#general-fields");
  generalHost.replaceChildren();
  generalInfoEditor = document.createElement("textarea");
  generalInfoEditor.rows = 24;
  generalInfoEditor.spellcheck = false;
  generalInfoEditor.value = JSON.stringify(siteContent.generalInfo, null, 2);
  generalInfoEditor.addEventListener("input", () => {
    try {
      const nextValue = JSON.parse(generalInfoEditor.value);
      if (!nextValue || Array.isArray(nextValue) || typeof nextValue !== "object") {
        throw new Error("The general information value must be a JSON object.");
      }
      siteContent.generalInfo = nextValue;
      generalInfoValid = true;
      saveButton.disabled = false;
    } catch (error) {
      generalInfoValid = false;
      saveButton.disabled = true;
      showStatus(`General information JSON is not valid yet: ${error.message}`, true);
    }
  });
  generalHost.append(makeLabel("General information JSON", generalInfoEditor));
}

function fillPicker(picker, records, getValue, getLabel, selectedValue) {
  picker.replaceChildren();
  records.forEach((record) => {
    const option = document.createElement("option");
    option.value = getValue(record);
    option.textContent = getLabel(record);
    picker.append(option);
  });
  if (records.some((record) => getValue(record) === selectedValue)) {
    picker.value = selectedValue;
  } else if (records.length) {
    picker.value = getValue(records[0]);
  }
}

function renderInstitutionPicker() {
  const picker = document.querySelector("#institution-picker");
  fillPicker(
    picker,
    siteContent.institutions,
    (record) => record.id,
    (record) => `${record.faculty || "New institution"} — ${record.city || "No city"}${record.visible === false ? " (hidden)" : ""}`,
    selectedInstitutionId
  );
  selectedInstitutionId = picker.value;
}

function renderProgramPicker() {
  const picker = document.querySelector("#program-picker");
  fillPicker(
    picker,
    siteContent.programs,
    (record) => record.id,
    (record) => {
      const institution = siteContent.institutions.find((item) => item.id === record.institutionId);
      return `${record.label || "New program"} — ${institution ? `${institution.faculty} / ${institution.city}` : "No institution"}${record.visible === false ? " (hidden)" : ""}`;
    },
    selectedProgramId
  );
  selectedProgramId = picker.value;
}

function renderBudgetPicker() {
  const picker = document.querySelector("#budget-picker");
  fillPicker(
    picker,
    siteContent.cityBudgets,
    (record) => record.city,
    (record) => record.city,
    selectedBudgetCity
  );
  selectedBudgetCity = picker.value;
}

function renderRecordFields(hostSelector, record, fieldKeys, largeKeys, updateRecord) {
  const host = document.querySelector(hostSelector);
  host.replaceChildren();
  fieldKeys.forEach((key) => {
    if (key === "visible") {
      host.append(makeVisibilityField(record[key], (value) => updateRecord(key, value)));
      return;
    }
    if (key === "institutionId") {
      const select = document.createElement("select");
      siteContent.institutions.forEach((institution) => {
        const option = document.createElement("option");
        option.value = institution.id;
        option.textContent = `${institution.faculty} — ${institution.city}`;
        select.append(option);
      });
      select.value = record[key] || "";
      select.addEventListener("change", () => updateRecord(key, select.value));
      host.append(makeLabel("Institution", select));
      return;
    }
    if (key === "field") {
      const select = document.createElement("select");
      [
        ["health", "Medicine & health"],
        ["business", "Business"],
        ["engineering", "Engineering & IT"],
        ["science", "Science & humanities"]
      ].forEach(([value, label]) => {
        const option = document.createElement("option");
        option.value = value;
        option.textContent = label;
        select.append(option);
      });
      select.value = record[key] || "health";
      select.addEventListener("change", () => updateRecord(key, select.value));
      host.append(makeLabel("Study field", select));
      return;
    }
    const value = Array.isArray(record[key]) ? record[key].join("\n") : record[key];
    const control = makeTextField(value, largeKeys.includes(key), (nextValue) => {
      updateRecord(key, key === "details" ? nextValue.split(/\r?\n/).map((line) => line.trim()).filter(Boolean) : nextValue);
    }, key);
    host.append(makeLabel(prettyLabel(key), control));
  });
}

function renderInstitutionForm() {
  const institution = siteContent.institutions.find((record) => record.id === selectedInstitutionId);
  if (!institution) {
    document.querySelector("#institution-form").replaceChildren();
    return;
  }
  renderRecordFields(
    "#institution-form",
    institution,
    ["university", "faculty", "city", "address", "history", "highlight", "accommodation", "visible"],
    ["address", "history", "highlight", "accommodation"],
    (key, value) => {
      institution[key] = value;
      if (["university", "faculty", "city"].includes(key)) {
        siteContent.programs.filter((program) => program.institutionId === institution.id).forEach((program) => {
          program.university = institution.university;
          program.faculty = institution.faculty;
          program.city = institution.city;
        });
        renderInstitutionPicker();
        renderProgramPicker();
      }
    }
  );
}

function renderProgramForm() {
  const program = siteContent.programs.find((record) => record.id === selectedProgramId);
  if (!program) {
    document.querySelector("#program-form").replaceChildren();
    return;
  }
  renderRecordFields(
    "#program-form",
    program,
    ["institutionId", "field", "label", "description", "details", "visible"],
    ["description", "details"],
    (key, value) => {
      program[key] = value;
      if (key === "label" || key === "institutionId") renderProgramPicker();
    }
  );
}

function renderBudgetForm() {
  const budget = siteContent.cityBudgets.find((record) => record.city === selectedBudgetCity);
  if (!budget) {
    document.querySelector("#budget-form").replaceChildren();
    return;
  }
  renderRecordFields(
    "#budget-form",
    budget,
    ["city", "monthlyBaseline", "apartmentRent", "total", "note"],
    ["note"],
    (key, value) => {
      const oldCity = budget.city;
      budget[key] = value;
      if (key === "city") {
        selectedBudgetCity = value;
        renderBudgetPicker();
      }
      if (key === "city" && oldCity !== value) renderBudgetForm();
    }
  );
}

function renderAllEditors() {
  renderSiteFields();
  renderInstitutionPicker();
  renderProgramPicker();
  renderBudgetPicker();
  renderInstitutionForm();
  renderProgramForm();
  renderBudgetForm();
}

async function readJsonResponse(response) {
  let result;
  try {
    result = await response.json();
  } catch {
    throw new Error("The server returned an invalid response. Check PHP configuration and server logs.");
  }
  if (!response.ok) throw new Error(result.error || `Request failed with HTTP ${response.status}.`);
  return result;
}

async function loadSavedContent() {
  const response = await fetch("api/site-content.php", { cache: "no-store", credentials: "same-origin" });
  const result = await readJsonResponse(response);
  siteContent = result.content || JSON.parse(JSON.stringify(window.STUDY_SERBIA_DEFAULTS));
  if (!result.content) showStatus("The database has no saved content yet. You are editing the bundled site baseline; save to publish it.", false);
  renderAllEditors();
  authScreen.hidden = true;
  editor.hidden = false;
}

async function refreshAuthState() {
  const response = await fetch("api/auth.php", { cache: "no-store", credentials: "same-origin" });
  const state = await readJsonResponse(response);
  csrfToken = state.csrfToken;
  if (state.authenticated) {
    await loadSavedContent();
    return;
  }
  editor.hidden = true;
  authScreen.hidden = false;
  loginForm.hidden = state.needsSetup;
  setupForm.hidden = !state.needsSetup;
  authDescription.textContent = state.needsSetup
    ? "First-time setup is available because no administrator account exists."
    : "Sign in to manage published content.";
}

async function postAuth(payload) {
  const response = await fetch("api/auth.php", {
    method: "POST",
    credentials: "same-origin",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ ...payload, csrfToken })
  });
  const result = await readJsonResponse(response);
  if (result.csrfToken) csrfToken = result.csrfToken;
  return result;
}

loginForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const formData = new FormData(loginForm);
  try {
    await postAuth({
      action: "login",
      username: formData.get("username"),
      password: formData.get("password")
    });
    await refreshAuthState();
    showStatus("Signed in. Review and save your changes when ready.", false);
  } catch (error) {
    showStatus(error.message, true);
  }
});

setupForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const formData = new FormData(setupForm);
  try {
    await postAuth({
      action: "setup",
      setupKey: formData.get("setupKey"),
      username: formData.get("username"),
      password: formData.get("password")
    });
    await refreshAuthState();
    showStatus("Administrator created. Save site content to publish the initial database copy.", false);
  } catch (error) {
    showStatus(error.message, true);
  }
});

document.querySelectorAll(".admin-tabs button").forEach((button) => {
  button.addEventListener("click", () => {
    document.querySelectorAll(".admin-tabs button").forEach((tab) => tab.classList.toggle("is-active", tab === button));
    document.querySelectorAll(".editor-panel").forEach((panel) => {
      panel.hidden = panel.id !== `panel-${button.dataset.tab}`;
    });
  });
});

document.querySelector("#institution-picker").addEventListener("change", (event) => {
  selectedInstitutionId = event.target.value;
  renderInstitutionForm();
});
document.querySelector("#program-picker").addEventListener("change", (event) => {
  selectedProgramId = event.target.value;
  renderProgramForm();
});
document.querySelector("#budget-picker").addEventListener("change", (event) => {
  selectedBudgetCity = event.target.value;
  renderBudgetForm();
});

document.querySelector("#add-institution").addEventListener("click", () => {
  const id = `institution-${crypto.randomUUID()}`;
  siteContent.institutions.push({
    id, university: "", faculty: "", city: "", address: "", history: "", highlight: "",
    accommodation: "", visible: false
  });
  selectedInstitutionId = id;
  renderAllEditors();
});

document.querySelector("#add-program").addEventListener("click", () => {
  const id = `program-${crypto.randomUUID()}`;
  siteContent.programs.push({
    id,
    institutionId: siteContent.institutions[0]?.id || "",
    field: "health",
    label: "",
    description: "",
    details: [],
    visible: false
  });
  selectedProgramId = id;
  renderAllEditors();
});

document.querySelector("#add-budget").addEventListener("click", () => {
  let city = "New city";
  let suffix = 2;
  while (siteContent.cityBudgets.some((budget) => budget.city === city)) {
    city = `New city ${suffix}`;
    suffix += 1;
  }
  siteContent.cityBudgets.push({
    city,
    monthlyBaseline: "Confirm local costs",
    apartmentRent: "Confirm local housing",
    total: "Not available",
    note: "Enter the source, date, and assumptions for this estimate."
  });
  selectedBudgetCity = city;
  renderAllEditors();
});

saveButton.addEventListener("click", async () => {
  if (!generalInfoValid) {
    showStatus("Fix the general information JSON before saving.", true);
    return;
  }
  saveButton.disabled = true;
  try {
    const response = await fetch("api/site-content.php", {
      method: "PUT",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-CSRF-Token": csrfToken
      },
      body: JSON.stringify({ csrfToken, content: siteContent })
    });
    await readJsonResponse(response);
    saveTime.textContent = `Last saved: ${new Date().toLocaleString()}.`;
    showStatus("Changes saved to MySQL and published to the public site.", false);
  } catch (error) {
    showStatus(error.message, true);
  } finally {
    saveButton.disabled = !generalInfoValid;
  }
});

document.querySelector("#logout-button").addEventListener("click", async () => {
  try {
    await postAuth({ action: "logout" });
    await refreshAuthState();
    showStatus("You have signed out.", false);
  } catch (error) {
    showStatus(error.message, true);
  }
});

refreshAuthState().catch((error) => {
  authScreen.hidden = false;
  authDescription.textContent = "The backoffice API is unavailable. Check the Hostinger setup instructions and server configuration.";
  loginForm.hidden = true;
  setupForm.hidden = true;
  showStatus(error.message, true);
});
