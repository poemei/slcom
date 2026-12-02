/*
 * Sparkles Entertainment
 * Communications.lsl v1.0.2
 * HTTPS / JSON relay
 */
// [AI:GPT-6.2 | 2026-12-02]
string VERSION = "1.0.2";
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
string sentEndpoint = "";
string registeredEndpoint = "";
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
        inbound = "AVAILABLE (NOT REGISTERED)";
        if (registeredEndpoint == secureURL)
        {
            inbound = "REGISTERED";
        }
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
        registeredEndpoint = "";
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
    // [AI:GPT-6.2 | 2026-12-02]
    sentEndpoint = secureURL;
    string payload = llList2Json(JSON_OBJECT, ["action", "heartbeat"]);
    if (sentEndpoint == "")
    {
        payload = llJsonSetValue(payload, ["endpoint"], JSON_NULL);
    }
    else
    {
        payload = llJsonSetValue(payload, ["endpoint"], sentEndpoint);
    }
    // [End AI:GPT-6.2]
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

        // [AI:GPT-6.2 | 2026-12-02]
        if (sentEndpoint != ""
            && sentEndpoint == secureURL
            && llJsonGetValue(body, ["endpoint_registered"]) == JSON_TRUE)
        {
            if (registeredEndpoint != secureURL)
            {
                llOwnerSay("SLCOM: Inbound endpoint registration acknowledged.");
            }
            registeredEndpoint = secureURL;
        }
        else
        {
            registeredEndpoint = "";
        }

        if (sentEndpoint != secureURL)
        {
            nextHeartbeat = lastContact;
        }
        // [End AI:GPT-6.2]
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
            registeredEndpoint = "";
            nextHeartbeat = llGetUnixTime();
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
            registeredEndpoint = "";
            nextHeartbeat = llGetUnixTime();
            nextURLRequest = llGetUnixTime() + RETRY_INTERVAL;
            llOwnerSay("SLCOM: Secure URL request denied.");
            updateHoverText();
            return;
        }
        // [AI:GPT-6.2 | 2026-12-02]
        // Authenticate the exact body, without exposing the relay secret.
        // Wire format: timestamp|nonce|relay UUID|ping|HMAC (base64).
        if (method != "POST" || SECRET == "" || SECRET == "YOUR_PRIVATE_API_KEY"
            || llStringLength(body) > 512)
        {
            llHTTPResponse(id, 403, "");
            return;
        }
        list fields = llParseStringKeepNulls(body, ["|"], []);
        if (llGetListLength(fields) != 5)
        {
            llHTTPResponse(id, 403, "");
            return;
        }
        string stamp = llList2String(fields, 0);
        string nonce = llList2String(fields, 1);
        string target = llList2String(fields, 2);
        string command = llList2String(fields, 3);
        string auth = llList2String(fields, 4);
        integer age = llGetUnixTime() - (integer)stamp;
        string signed = stamp + "|" + nonce + "|" + target + "|" + command;
        if (stamp != (string)((integer)stamp) || age < -30 || age > 60
            || llStringLength(nonce) != 32
            || target != (string)llGetKey() || command != "ping"
            || auth != llHMAC(SECRET, signed, "sha256"))
        {
            llHTTPResponse(id, 403, "");
            return;
        }
        string record = "slcom:ping:" + nonce;
        if (llLinksetDataRead(record) != ""
            || llLinksetDataWrite(record, stamp) != LINKSETDATA_OK)
        {
            llHTTPResponse(id, 403, "");
            return;
        }
        // Bound replay storage; expired entries cannot authorize requests.
        list records = llLinksetDataFindKeys("^slcom:ping:", 0, 0);
        integer i;
        for (i = 0; i < llGetListLength(records); ++i)
        {
            string old = llList2String(records, i);
            if (llGetUnixTime() - (integer)llLinksetDataRead(old) > 90)
            {
                llLinksetDataDelete(old);
            }
        }
        string reply = "pong|" + nonce + "|" + target;
        llHTTPResponse(id, 200, reply + "|" + llHMAC(SECRET, reply, "sha256"));
        llOwnerSay("SLCOM: Authenticated PHP ping received. PONG sent.");
        // [End AI:GPT-6.2]
    }
}
// [End AI:GPT-6.2]
