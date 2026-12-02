/*
 * Sparkles Entertainment
 * communications.lsl v1.0.4
 * HTTPS / JSON command polling
 */
// [AI:GPT-6.2 | 2026-12-02]
string VERSION = "1.0.4";
string ENDPOINT = "https://sparklesent.org/slcom/api";
string SECRET = "YOUR_PRIVATE_API_KEY";
integer HEARTBEAT_INTERVAL = 60;
integer RETRY_INTERVAL = 15;
integer REQUEST_TIMEOUT = 75;
integer online = FALSE;
integer queueReady = FALSE;
integer lastContact = 0;
integer failures = 0;
integer nextHeartbeat = 0;
integer requestStarted = 0;
key requestID = NULL_KEY;
string pendingPong = "";
string sentPong = "";
string sentSubscriberKey = "";
string sentSubscriber = "";

updateHoverText()
{
    string status = "CONNECTING";
    vector color = <1.0, 0.75, 0.0>;
    if (online)
    {
        status = "ONLINE";
        color = <0.20, 0.85, 0.35>;
    }
    else if (failures > 0)
    {
        status = "OFFLINE";
        color = <0.85, 0.20, 0.20>;
    }
    string queueStatus = "PENDING";
    if (queueReady) queueStatus = "READY";
    llSetText("✦ SPARKLES ENTERTAINMENT ✦\nCommunications Relay v" + VERSION
        + "\n\nSLCOM: " + status + "\nCommand Queue: " + queueStatus
        + "\nHTTPS / JSON\nsparklesent.org", color, 1.0);
}

communicationFailure(string reason)
{
    online = FALSE;
    queueReady = FALSE;
    ++failures;
    nextHeartbeat = llGetUnixTime() + RETRY_INTERVAL;
    if (failures == 1) llOwnerSay("SLCOM communication failure: " + reason);
    updateHoverText();
}

sendHeartbeat()
{
    if (requestID != NULL_KEY) return;
    if (SECRET == "" || SECRET == "YOUR_PRIVATE_API_KEY")
    {
        communicationFailure("Private key not configured.");
        return;
    }
    sentPong = pendingPong;
    string payload = llList2Json(JSON_OBJECT, ["action", "heartbeat", "queue_protocol", "1"]);
    payload = llJsonSetValue(payload, ["endpoint"], JSON_NULL);
    if (sentPong != "") payload = llJsonSetValue(payload, ["pong"], sentPong);
    // [AI:GPT-6.2 | 2026-12-02]
    sentSubscriberKey = "";
    sentSubscriber = "";
    list records = llLinksetDataFindKeys("^slcom:subscriber:", 0, 1);
    if (llGetListLength(records) > 0)
    {
        sentSubscriberKey = llList2String(records, 0);
        sentSubscriber = llLinksetDataRead(sentSubscriberKey);
        if (sentSubscriber != "")
            payload = llJsonSetValue(payload, ["subscriber"], sentSubscriber);
    }
    // [End AI:GPT-6.2]
    requestID = llHTTPRequest(ENDPOINT,
        [HTTP_METHOD, "POST", HTTP_MIMETYPE, "application/json",
         HTTP_CUSTOM_HEADER, "X-SLCOM-Key", SECRET, HTTP_VERIFY_CERT, TRUE], payload);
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
        pendingPong = llLinksetDataRead("slcom:queue:pong");
        updateHoverText();
        llOwnerSay("Sparkles Entertainment Relay v" + VERSION + "\nInitializing HTTPS communications...");
        sendHeartbeat();
        llSetTimerEvent(5.0);
    }
    on_rez(integer start_param) { llResetScript(); }
    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            llLinksetDataDelete("slcom:queue:pong");
            llResetScript();
        }
        else if (change & (CHANGED_REGION | CHANGED_REGION_START))
            nextHeartbeat = llGetUnixTime();
    }
    linkset_data(integer action, string name, string value)
    {
        if (action == LINKSETDATA_UPDATE && llSubStringIndex(name, "slcom:subscriber:") == 0)
            nextHeartbeat = llGetUnixTime();
    }
    touch_start(integer total_number)
    {
        if (llDetectedKey(0) != llGetOwner()) return;
        llOwnerSay("SLCOM v" + VERSION + "\nOnline: " + (string)online
            + "\nQueue ready: " + (string)queueReady + "\nFailures: " + (string)failures
            + "\nLast contact: " + (string)lastContact);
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
        else if (now >= nextHeartbeat) sendHeartbeat();
    }
    http_response(key id, integer status, list metadata, string body)
    {
        if (id != requestID) return;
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
        if (!online) llOwnerSay("SLCOM: Communications established.\nDatabase persistence verified.");
        online = TRUE;
        failures = 0;
        lastContact = llGetUnixTime();
        nextHeartbeat = lastContact + HEARTBEAT_INTERVAL;
        queueReady = llJsonGetValue(body, ["queue_ready"]) == JSON_TRUE;
        if (queueReady)
        {
            if (sentPong != "" && llJsonGetValue(body, ["acknowledged"]) == sentPong)
            {
                llOwnerSay("SLCOM: PONG acknowledged by PHP: " + sentPong);
                pendingPong = "";
                llLinksetDataDelete("slcom:queue:pong");
            }
            // [AI:GPT-6.2 | 2026-12-02]
            if (sentSubscriber != "" && sentSubscriberKey != ""
                && llJsonGetValue(body, ["subscriber_ack"]) == llJsonGetValue(sentSubscriber, ["id"])
                && llLinksetDataRead(sentSubscriberKey) == sentSubscriber)
            {
                if (llLinksetDataDelete(sentSubscriberKey) == LINKSETDATA_OK)
                {
                    llMessageLinked(LINK_SET, 742101, llJsonGetValue(sentSubscriber, ["action"]),
                        (key)llJsonGetValue(sentSubscriber, ["avatar"]));
                    nextHeartbeat = lastContact;
                }
            }
            // [End AI:GPT-6.2]
            string commandID = llJsonGetValue(body, ["command", "id"]);
            string command = llJsonGetValue(body, ["command", "action"]);
            if (command == "ping" && (key)commandID != NULL_KEY && llStringLength(commandID) == 36)
            {
                if (pendingPong == "" || pendingPong == commandID)
                {
                    if (pendingPong == "")
                    {
                        if (llLinksetDataWrite("slcom:queue:pong", commandID) == LINKSETDATA_OK)
                        {
                            pendingPong = commandID;
                            llOwnerSay("SLCOM: PING received: " + commandID + ". PONG queued.");
                        }
                    }
                    if (pendingPong != "") nextHeartbeat = lastContact;
                }
            }
        }
        updateHoverText();
    }
}
// [End AI:GPT-6.2]
