/**
 * Circulr Entertainment — booking requests → Google Sheet + email.
 *
 * Setup (once, about 5 minutes):
 * 1. Create a Google Sheet, e.g. "Circulr Booking Requests".
 * 2. In the Sheet: Extensions → Apps Script. Delete what is there and paste this whole file. Save.
 * 3. Deploy → New deployment → type "Web app".
 *      Execute as: Me      Who has access: Anyone
 *    Click Deploy and allow the permissions it asks for.
 * 4. Copy the Web app URL (it ends in /exec) and paste it into SHEET_URL at the top of site/site.js.
 * After editing this script later, use Deploy → Manage deployments → Edit → New version, so the URL stays the same.
 */
var NOTIFY = 'circulrentertainment@gmail.com';
var COLUMNS = [
  ['Received', 'received'], ['Request', 'request'], ['Artist', 'artist'], ['Artist city', 'artist_city'], ['What', 'what'],
  ['Name', 'name'], ['Organisation', 'org'], ['Date(s)', 'date'], ['Flexible', 'flexible'], ['City / venue', 'city'],
  ['Audience / guests', 'audience'], ['Budget', 'budget'], ['Phone', 'phone'], ['Email', 'email'],
  ['Extra', 'extra'], ['Details', 'details'], ['Page', 'page'], ['Status', 'status']
];

function doPost(e) {
  var lock = LockService.getScriptLock();
  lock.waitLock(20000);
  try {
    var d = JSON.parse(e.postData.contents || '{}');
    if (d.website) return out({ ok: true }); // spam trap
    if (!d.name || !(d.phone || d.email)) return out({ ok: false, error: 'missing fields' });
    d.received = new Date();
    d.status = 'New';
    var sh = sheet();
    sh.appendRow(COLUMNS.map(function (c) { return clean(d[c[1]]); }));
    var lines = COLUMNS.filter(function (c) { return c[1] !== 'status' && d[c[1]]; })
      .map(function (c) { return c[0] + ': ' + clean(d[c[1]]); });
    MailApp.sendEmail({
      to: NOTIFY,
      replyTo: d.email && /@/.test(d.email) ? d.email : NOTIFY,
      subject: 'New ' + clean(d.request) + ' request' + (d.artist ? ' — ' + clean(d.artist) : '') + ' from ' + clean(d.name),
      body: lines.join('\n') + '\n\nSheet: ' + SpreadsheetApp.getActiveSpreadsheet().getUrl()
    });
    return out({ ok: true });
  } catch (err) {
    return out({ ok: false, error: String(err) });
  } finally {
    lock.releaseLock();
  }
}

function doGet() { return out({ ok: true, service: 'circulr-bookings' }); }

function sheet() {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var sh = ss.getSheetByName('Requests') || ss.insertSheet('Requests');
  if (sh.getLastRow() === 0) {
    sh.appendRow(COLUMNS.map(function (c) { return c[0]; }));
    sh.getRange(1, 1, 1, COLUMNS.length).setFontWeight('bold').setBackground('#ec5100').setFontColor('#ffffff');
    sh.setFrozenRows(1);
  }
  return sh;
}

// Stops a value from being run as a spreadsheet formula and caps its length.
function clean(v) {
  if (v instanceof Date) return v;
  v = String(v == null ? '' : v).slice(0, 2000);
  return /^[=+\-@]/.test(v) ? "'" + v : v;
}

function out(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
