(function () {
  function warnFileProtocol() {
    if (location.protocol !== "file:") return;
    var b = document.createElement("div");
    b.style.cssText =
      "background:#fef3c7;color:#92400e;padding:12px 16px;margin:0;font:14px/1.45 Arial,sans-serif;border-bottom:2px solid #d97706;";
    b.innerHTML =
      "<strong>You are using file://</strong> — PHP will not run. Copy this project to " +
      "<code>C:\\xampp\\htdocs\\</code>, start <strong>Apache</strong> in XAMPP, then open " +
      "<strong>http://localhost/&lt;folder&gt;/HOME.html</strong>";
    document.body.insertBefore(b, document.body.firstChild);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", warnFileProtocol);
  } else {
    warnFileProtocol();
  }

  /**
   * POST JSON and parse JSON body; throws with a clear message if the server returns HTML (e.g. PHP error or 404).
   */
  window.hsGetJson = function (url) {
    return fetch(url, { credentials: "include" }).then(function (r) {
      return r.text().then(function (text) {
        var data;
        try {
          data = text ? JSON.parse(text) : {};
        } catch (ignore) {
          var hint =
            location.protocol === "file:"
              ? "Do not open pages from the Desktop with double-click. Use XAMPP: http://localhost/<folder>/..."
              : "Check Apache is running and the URL starts with http://localhost/ — not file://";
          throw new Error(
            "Server did not return JSON (PHP may be off or the API path is wrong). " + hint
          );
        }
        return { httpOk: r.ok, status: r.status, data: data };
      });
    });
  };

  window.hsPostJson = function (url, bodyObj) {
    return fetch(url, {
      method: "POST",
      credentials: "include",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(bodyObj)
    }).then(function (r) {
      return r.text().then(function (text) {
        var data;
        try {
          data = text ? JSON.parse(text) : {};
        } catch (ignore) {
          var hint =
            location.protocol === "file:"
              ? "Do not open pages from the Desktop with double-click. Use XAMPP: http://localhost/<folder>/..."
              : "Check Apache is running and the URL starts with http://localhost/ — not file://";
          throw new Error(
            "Server did not return JSON (PHP may be off or the API path is wrong). " + hint
          );
        }
        return { httpOk: r.ok, status: r.status, data: data };
      });
    });
  };

  /**
   * If the API says the user is not logged in (or wrong role), go to login.
   * Returns true if a redirect was triggered.
   */
  window.hsRedirectIfAuthNeeded = function (r) {
    if (!r) {
      return false;
    }
    if (r.status === 401 || r.status === 403) {
      window.location.href = "login.html";
      return true;
    }
    var err = r.data && r.data.error;
    if (
      err === "Authentication required." ||
      err === "Forbidden for this role."
    ) {
      window.location.href = "login.html";
      return true;
    }
    return false;
  };

  window.hsXamppHelp = function () {
    if (location.protocol === "file:") {
      return "Use XAMPP: put the project in htdocs, start Apache, open http://localhost/<folder>/ (not file://).";
    }
    return "Use XAMPP: start Apache, open this site as http://localhost/<folder>/... and ensure the api/ folder is inside that folder.";
  };
})();
