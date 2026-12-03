/*
 * Sparkles Entertainment
 * hud.lsl v1.0.3
 * HTTPS subscription client with fixed relay identifier.
 */
// [AI:GPT-6.2 | 2026-12-02]
string ENDPOINT = "https://sparklesent.org/slcom/hud";
string RELAY_UUID = "39d9b942-f516-10d8-ab9c-35fc77e06e3a";
integer channel;
integer listener;
integer expires;
key requestID = NULL_KEY;
integer requestStarted;
list labels;
list actions;
list urls;

closeMenu()
{
    if (listener) llListenRemove(listener);
    listener = 0;
    expires = 0;
}

openListener()
{
    closeMenu();
    channel = -100000 - (integer)llFrand(1000000000.0);
    listener = llListen(channel, "", llGetOwner(), "");
    expires = llGetUnixTime() + 60;
}

sendRequest(string action)
{
    if (requestID != NULL_KEY)
    {
        llOwnerSay("Sparkles: Please wait for the current request.");
        return;
    }
    string body = llList2Json(JSON_OBJECT, ["action", action, "id", (string)llGenerateKey(), "relay", RELAY_UUID]);
    requestID = llHTTPRequest(ENDPOINT,
        [HTTP_METHOD, "POST", HTTP_MIMETYPE, "application/json",
         HTTP_VERIFY_CERT, TRUE], body);
    if (requestID == NULL_KEY)
        llOwnerSay("Sparkles: Unable to connect. Touch to retry.");
    else requestStarted = llGetUnixTime();
}

default
{
    state_entry()
    {
        llLinksetDataDelete("slcom:hud:token");
        llLinksetDataDelete("slcom:hud:owner");
        llSetTimerEvent(5.0);
    }
    on_rez(integer p) { llResetScript(); }
    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            llResetScript();
        }
    }
    touch_start(integer count)
    {
        if (llDetectedKey(0) != llGetOwner()) return;
        if (requestID != NULL_KEY) return;
        closeMenu();
        sendRequest("menu");
    }
    listen(integer ch, string name, key avatar, string message)
    {
        if (avatar != llGetOwner() || ch != channel || llGetUnixTime() > expires) return;
        closeMenu();
        if (message == "Close") return;
        integer pos = llListFindList(labels, [message]);
        if (pos != -1)
        {
            string action = llList2String(actions, pos);
            if (action == "open_url")
            {
                string url = llList2String(urls, pos);
                if (llSubStringIndex(url, "https://") == 0)
                    llLoadURL(llGetOwner(), "Open " + message + "?", url);
                else llOwnerSay("Sparkles: Invalid link.");
            }
            else sendRequest(action);
        }
    }
    timer()
    {
        integer now = llGetUnixTime();
        if (listener && now > expires) closeMenu();
        if (requestID != NULL_KEY && now - requestStarted > 75)
        {
            requestID = NULL_KEY;
            llOwnerSay("Sparkles: Request timed out. Touch to retry.");
        }
    }
    http_response(key id, integer status, list metadata, string body)
    {
        if (id != requestID) return;
        requestID = NULL_KEY;
        if (status == 403)
        {
            llOwnerSay("Sparkles: HTTP 403 — request rejected by server.");
            return;
        }
        if (status != 200)
        {
            llOwnerSay("Sparkles: HTTP " + (string)status + " from /slcom/hud.");
            return;
        }
        if (llJsonGetValue(body, ["status"]) != "success"
            || llJsonGetValue(body, ["service"]) != "SLCOM-HUD")
        {
            llOwnerSay("Sparkles: HTTP 200 but invalid SLCOM-HUD response. Check PHP route and JSON output.");
            return;
        }
        string stateText = "Not subscribed";
        if (llJsonGetValue(body, ["subscribed"]) == JSON_TRUE) stateText = "Subscribed";
        labels = [];
        actions = [];
        urls = [];
        integer i;
        for (i = 0; i < 11; ++i)
        {
            string label = llJsonGetValue(body, ["menu", i, "label"]);
            string action = llJsonGetValue(body, ["menu", i, "action"]);
            if (label == JSON_INVALID || action == JSON_INVALID) jump menuDone;
            if (label != "" && label != "Close" && llStringLength(label) <= 24
                && llListFindList(labels, [label]) == -1)
            {
                labels += [label];
                actions += [action];
                urls += [llJsonGetValue(body, ["menu", i, "url"])];
            }
        }
        @menuDone;
        openListener();
        llDialog(llGetOwner(), "Sparkles Entertainment\n" + stateText, labels + ["Close"], channel);
    }
}
// [End AI:GPT-6.2]
