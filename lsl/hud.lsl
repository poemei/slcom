/*
 * Sparkles Entertainment
 * hud.lsl v1.0.0
 * Avatar-scoped HTTPS subscription client.
 */
// [AI:GPT-6.2 | 2026-12-02]
string ENDPOINT = "https://sparklesent.org/slcom/hud";
string TOKEN_KEY = "slcom:hud:token";
string OWNER_KEY = "slcom:hud:owner";
string token = "";
integer channel;
integer listener;
integer expires;
integer pairing;
key requestID = NULL_KEY;
integer requestStarted;
list labels;
list actions;

closeMenu()
{
    if (listener) llListenRemove(listener);
    listener = 0;
    expires = 0;
    pairing = FALSE;
}

openListener()
{
    closeMenu();
    channel = -100000 - (integer)llFrand(1000000000.0);
    listener = llListen(channel, "", llGetOwner(), "");
    expires = llGetUnixTime() + 60;
}

pairMenu()
{
    openListener();
    pairing = TRUE;
    llTextBox(llGetOwner(), "Enter your private Sparkles HUD pairing code.", channel);
}

sendRequest(string action)
{
    if (requestID != NULL_KEY)
    {
        llOwnerSay("Sparkles: Please wait for the current request.");
        return;
    }
    string body = llList2Json(JSON_OBJECT, ["action", action, "id", (string)llGenerateKey()]);
    requestID = llHTTPRequest(ENDPOINT,
        [HTTP_METHOD, "POST", HTTP_MIMETYPE, "application/json",
         HTTP_CUSTOM_HEADER, "X-SLCOM-HUD", token, HTTP_VERIFY_CERT, TRUE], body);
    if (requestID == NULL_KEY)
        llOwnerSay("Sparkles: Unable to connect. Touch to retry.");
    else requestStarted = llGetUnixTime();
}

default
{
    state_entry()
    {
        if (llLinksetDataRead(OWNER_KEY) != (string)llGetOwner())
        {
            llLinksetDataDelete(TOKEN_KEY);
            llLinksetDataWrite(OWNER_KEY, (string)llGetOwner());
        }
        token = llLinksetDataRead(TOKEN_KEY);
        llSetTimerEvent(5.0);
    }
    on_rez(integer p) { llResetScript(); }
    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            llLinksetDataDelete(TOKEN_KEY);
            llLinksetDataDelete(OWNER_KEY);
            llResetScript();
        }
    }
    touch_start(integer count)
    {
        if (llDetectedKey(0) != llGetOwner()) return;
        if (requestID != NULL_KEY) return;
        if (token == "") pairMenu();
        else sendRequest("menu");
    }
    listen(integer ch, string name, key avatar, string message)
    {
        if (avatar != llGetOwner() || ch != channel || llGetUnixTime() > expires) return;
        integer wasPairing = pairing;
        closeMenu();
        if (wasPairing)
        {
            message = llToLower(llStringTrim(message, STRING_TRIM));
            if (llStringLength(message) != 64)
            {
                llOwnerSay("Sparkles: Invalid pairing code.");
                return;
            }
            token = message;
            sendRequest("menu");
            return;
        }
        if (message == "Close") return;
        integer pos = llListFindList(labels, [message]);
        if (pos != -1) sendRequest(llList2String(actions, pos));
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
            token = "";
            llLinksetDataDelete(TOKEN_KEY);
            llOwnerSay("Sparkles: Pairing rejected. Touch to enter a valid code.");
            return;
        }
        if (status != 200 || llJsonGetValue(body, ["status"]) != "success"
            || llJsonGetValue(body, ["service"]) != "SLCOM-HUD")
        {
            llOwnerSay("Sparkles: Service unavailable. Touch to retry.");
            return;
        }
        if (llLinksetDataRead(TOKEN_KEY) != token)
        {
            if (llLinksetDataWrite(TOKEN_KEY, token) != LINKSETDATA_OK)
                llOwnerSay("Sparkles: Pairing could not be saved permanently.");
        }
        string stateText = "Not subscribed";
        if (llJsonGetValue(body, ["subscribed"]) == JSON_TRUE) stateText = "Subscribed";
        labels = [];
        actions = [];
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
            }
        }
        @menuDone;
        openListener();
        llDialog(llGetOwner(), "Sparkles Entertainment\n" + stateText, labels + ["Close"], channel);
    }
}
// [End AI:GPT-6.2]
