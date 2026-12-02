/*
 * Sparkles Entertainment
 * Communications.lsl v1.0.0
 * HTTPS / JSON relay
 */
// [AI:GPT-6.2 | 2026-12-02]
string VERSION = "1.0.0";
string ENDPOINT = "https://sparklesent.org/slcom/api";
string SECRET = "YOUR_PRIVATE_API_KEY";
integer HEARTBEAT_INTERVAL = 60;
integer RETRY_INTERVAL = 15;
integer REQUEST_TIMEOUT = 75;
integer online = FALSE;
integer lastContact = 0;
integer failures = 0;
integer nextHeartbeat = 0;
integer requestStarted = 0;
integer nextURLRequest = 0;
key requestID = NULL_KEY;
key urlRequestID = NULL_KEY;
string secureURL = "";
vector ONLINE_COLOR = <0.20, 0.85, 0.35>;
vector OFFLINE_COLOR = <0.85, 0.20, 0.20>;
vector WAITING_COLOR = <1.00, 0.75, 0.00>;

updateHoverText()
{
    string status = "CONNECTING";
    vector color = WAITING_COLOR;
    if (online)
    {
        status = "ONLINE";
        color = ONLINE_COLOR;
    }
    else if (failures > 0)
    {
        status = "OFFLINE";
        color = OFFLINE_COLOR;
    }
    string inbound = "PENDING";
    if (secureURL != "")
    {
        inbound = "AVAILABLE";
    }
    llSetText(
        "✦ SPARKLES ENTERTAINMENT ✦\n"
        + "Communications Relay v" + VERSION
        + "\n\nSLCOM: " + status
        + "\nInbound: " + inbound
        + "\nHTTPS / JSON\nsparklesent.org", color, 1.0
    );
}

reportStatus()
{
    string status = "OFFLINE";
    if (online)
    {
        status = "ONLINE";
    }
    llOwnerSay("Sparkles Entertainment Communications"
        + "\nVersion: " + VERSION
        + "\nStatus: " + status
        + "\nObject UUID: " + (string)llGetKey()
        + "\nRegion: " + llGetRegionName()
        + "\nLast Contact: " + (string)lastContact
        + "\nFailures: " + (string)failures);
    if (secureURL != "")
    {
        llOwnerSay("Secure inbound endpoint acquired.");
    }
}

requestSecureEndpoint()
{
    if (urlRequestID != NULL_KEY)
    {
        return;
    }
    if (secureURL != "")
    {
        llReleaseURL(secureURL);
        secureURL = "";
    }
    urlRequestID = llRequestSecureURL();
    nextURLRequest = llGetUnixTime() + RETRY_INTERVAL;
    updateHoverText();
}

communicationFailure(string reason)
{
    online = FALSE;
    ++failures;
    nextHeartbeat = llGetUnixTime() + RETRY_INTERVAL;
    if (failures == 1)
    {
        llOwnerSay("SLCOM communication failure: " + reason);
    }
    updateHoverText();
}

sendHeartbeat()
{
    if (requestID != NULL_KEY)
    {
        return;
    }
    if (SECRET == "" || SECRET == "YOUR_PRIVATE_API_KEY")
    {
        communicationFailure("Private key not configured.");
        return;
    }
    string payload = llList2Json(JSON_OBJECT, ["action", "heartbeat"]);
    requestID = llHTTPRequest(ENDPOINT,
        [HTTP_METHOD, "POST", HTTP_MIMETYPE, "application/json",
         HTTP_CUSTOM_HEADER, "X-SLCOM-Key", SECRET, HTTP_VERIFY_CERT, TRUE],
        payload);
    if (requestID == NULL_KEY)
    {
        communicationFailure("Request could not be queued.");
        return;
    }
    requestStarted = llGetUnixTime();
}

default
{
    state_entry()
    {
        llSetClickAction(CLICK_ACTION_TOUCH);
        updateHoverText();
        llOwnerSay("Sparkles Entertainment Relay v" + VERSION + "\nInitializing communications...");
        requestSecureEndpoint();
        sendHeartbeat();
        llSetTimerEvent(5.0);
    }
    on_rez(integer start_param)
    {
        llResetScript();
    }
    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            llResetScript();
        }
        else if (change & (CHANGED_REGION | CHANGED_REGION_START))
        {
            urlRequestID = NULL_KEY;
            requestSecureEndpoint();
            nextHeartbeat = llGetUnixTime();
        }
    }
    touch_start(integer total_number)
    {
        if (llDetectedKey(0) != llGetOwner())
        {
            return;
        }
        reportStatus();
        sendHeartbeat();
    }
    timer()
    {
        integer now = llGetUnixTime();
        if (requestID != NULL_KEY)
        {
            if (now - requestStarted > REQUEST_TIMEOUT)
            {
                requestID = NULL_KEY;
                communicationFailure("Request timed out.");
            }
        }
        else if (now >= nextHeartbeat)
        {
            sendHeartbeat();
        }
        if (secureURL == "" && urlRequestID == NULL_KEY && now >= nextURLRequest)
        {
            requestSecureEndpoint();
        }
    }
    http_response(key id, integer status, list metadata, string body)
    {
        if (id != requestID)
        {
            return;
        }
        requestID = NULL_KEY;
        if (status != 200)
        {
            communicationFailure("HTTP " + (string)status);
            return;
        }
        if (llJsonGetValue(body, ["status"]) != "success"
            || llJsonGetValue(body, ["service"]) != "SLCOM"
            || llJsonGetValue(body, ["action"]) != "heartbeat"
            || llJsonGetValue(body, ["persisted"]) != JSON_TRUE)
        {
            communicationFailure("Invalid SLCOM response.");
            return;
        }
        if (!online)
        {
            llOwnerSay("SLCOM: Communications established.\nDatabase persistence verified.");
        }
        online = TRUE;
        failures = 0;
        lastContact = llGetUnixTime();
        nextHeartbeat = lastContact + HEARTBEAT_INTERVAL;
        updateHoverText();
    }
    http_request(key id, string method, string body)
    {
        if (method == URL_REQUEST_GRANTED)
        {
            if (id != urlRequestID)
            {
                llReleaseURL(body);
                return;
            }
            urlRequestID = NULL_KEY;
            secureURL = body;
            llOwnerSay("SLCOM: Secure inbound endpoint acquired.");
            updateHoverText();
            return;
        }
        if (method == URL_REQUEST_DENIED)
        {
            if (id != urlRequestID)
            {
                return;
            }
            urlRequestID = NULL_KEY;
            secureURL = "";
            nextURLRequest = llGetUnixTime() + RETRY_INTERVAL;
            llOwnerSay("SLCOM: Secure URL request denied.");
            updateHoverText();
            return;
        }
        llHTTPResponse(id, 403, "");
    }
}
// [End AI:GPT-6.2]
