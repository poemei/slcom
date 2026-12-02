/*
 * Sparkles Entertainment
 * distributor.lsl v1.0.0
 * Sends one approved announcement per command.
 */
// [AI:GPT-6.2 | 2026-12-02]
integer REQUEST = 742102;
integer RESULT = 742103;
string RECORD = "slcom:distribution:attempt";

default
{
    link_message(integer sender, integer number, string payload, key command)
    {
        if (number != REQUEST || command == NULL_KEY) return;
        key avatar = (key)llJsonGetValue(payload, ["avatar"]);
        string message = llJsonGetValue(payload, ["message"]);
        if (avatar == NULL_KEY || message == JSON_INVALID || message == ""
            || llStringLength(message) > 600) return;

        string previous = llLinksetDataRead(RECORD);
        if (previous == (string)command)
        {
            llMessageLinked(LINK_SET, RESULT, "attempted", command);
            return;
        }

        llInstantMessage(avatar, "Sparkles Entertainment\n" + message);
        if (llLinksetDataWrite(RECORD, (string)command) == LINKSETDATA_OK)
            llMessageLinked(LINK_SET, RESULT, "attempted", command);
    }

    changed(integer change)
    {
        if (change & CHANGED_OWNER)
        {
            llLinksetDataDelete(RECORD);
            llResetScript();
        }
    }
}
// [End AI:GPT-6.2]
