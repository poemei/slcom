/*
 * Sparkles Entertainment
 * subscriber.lsl v1.0.0
 * Subscriber touch menu and persistent request queue.
 */
// [AI:GPT-6.2 | 2026-12-02]
integer channel;
integer listener;
integer RESULT = 742101;
list sessions;

default
{
    state_entry()
    {
        channel = -100000 - (integer)llFrand(1000000000.0);
        listener = llListen(channel, "", NULL_KEY, "");
        llSetTimerEvent(15.0);
    }

    on_rez(integer parameter) { llResetScript(); }

    touch_start(integer count)
    {
        integer i;
        for (i = 0; i < count; ++i)
        {
            key avatar = llDetectedKey(i);
            if (avatar != llGetOwner())
            {
                integer pos = llListFindList(sessions, [avatar]);
                if (pos != -1) sessions = llDeleteSubList(sessions, pos, pos + 1);
                if (llGetListLength(sessions) >= 64)
                    sessions = llDeleteSubList(sessions, 0, 1);
                sessions += [avatar, llGetUnixTime() + 60];
                llDialog(avatar, "Sparkles Entertainment\nChoose your subscription preference.",
                    ["Subscribe", "Unsubscribe", "Cancel"], channel);
            }
        }
    }

    listen(integer ch, string name, key avatar, string choice)
    {
        integer pos = llListFindList(sessions, [avatar]);
        if (pos == -1) return;
        integer expires = llList2Integer(sessions, pos + 1);
        sessions = llDeleteSubList(sessions, pos, pos + 1);
        if (llGetUnixTime() > expires) return;
        if (choice != "Subscribe" && choice != "Unsubscribe") return;

        string record = "slcom:subscriber:" + (string)avatar;
        if (llLinksetDataRead(record) != "")
        {
            llRegionSayTo(avatar, 0, "Sparkles Entertainment: Your previous request is still pending.");
            return;
        }
        string request = llList2Json(JSON_OBJECT,
            ["id", (string)llGenerateKey(), "avatar", (string)avatar,
             "action", llToLower(choice)]);
        if (llLinksetDataWrite(record, request) != LINKSETDATA_OK)
        {
            llRegionSayTo(avatar, 0, "Sparkles Entertainment: Unable to queue your request. Please try again.");
            return;
        }
        llRegionSayTo(avatar, 0, "Sparkles Entertainment: " + choice
            + " request received. Awaiting confirmation.");
    }

    timer()
    {
        integer i;
        for (i = llGetListLength(sessions) - 2; i >= 0; i -= 2)
        {
            if (llList2Integer(sessions, i + 1) < llGetUnixTime())
                sessions = llDeleteSubList(sessions, i, i + 1);
        }
    }

    link_message(integer sender, integer number, string message, key avatar)
    {
        if (number != RESULT || avatar == NULL_KEY) return;
        if (message == "subscribe")
            llInstantMessage(avatar, "Sparkles Entertainment: You are subscribed. Welcome to Sparkles!");
        else if (message == "unsubscribe")
            llInstantMessage(avatar, "Sparkles Entertainment: You have been unsubscribed.");
    }

    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            // Do not send another owner's queued requests after transfer.
            list records = llLinksetDataFindKeys("^slcom:subscriber:", 0, 0);
            integer i;
            for (i = 0; i < llGetListLength(records); ++i)
                llLinksetDataDelete(llList2String(records, i));
            llResetScript();
        }
    }
}
// [End AI:GPT-6.2]
