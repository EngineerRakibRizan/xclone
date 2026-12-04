import type { Metadata } from "next";
import { CustomText, LegalPage } from "@/components/legal-page";
import { PLATFORM } from "@/lib/config";
import { getNetwork, loadPageText } from "@/lib/network";

export const metadata: Metadata = { title: "Privacy" };

export default function PrivacyPage() {
  return (
    <LegalPage title="Privacy">
      <Privacy />
    </LegalPage>
  );
}

async function Privacy() {
  const result = await getNetwork();
  const name = result.state === "ok" ? result.network.name : "this community";

  // The network's own text, when its administrator has written one.
  const custom = result.state === "ok" && result.network.has_custom_privacy ? await loadPageText(result.network.slug, "privacy") : null;
  if (custom) {
    return <CustomText text={custom} />;
  }

  return (
    <>
      <section>
        <h2>What is collected</h2>
        <ul>
          <li>What you give when you sign up: name, username, email address and date of birth.</li>
          <li>What you add to your profile: bio, location, website and photos.</li>
          <li>What you do here: your posts, replies, likes, reposts, follows and chosen topics.</li>
          <li>Your network address, briefly, to limit abuse.</li>
        </ul>
      </section>
      <section>
        <h2>Who can see it</h2>
        <p>
          Your profile and posts are visible to signed-in members of {name}. Your email address and date of birth are never shown to other members.
        </p>
      </section>
      <section>
        <h2>Kept inside this community</h2>
        <p>
          {name} runs on the {PLATFORM} platform alongside other businesses&rsquo; communities. Your account, your posts and your activity belong to {name} only. They are
          not visible to, or shared with, any other community on the platform.
        </p>
      </section>
      <section>
        <h2>Automated profiles</h2>
        <p>
          Automated profiles may reply to public posts. A reply made to you stays inside {name}. Your public posts may be sent to a language model provider only so
          that such a reply can be written. Private messages you send to an automated profile are read and answered by our team.
        </p>
      </section>
      <section>
        <h2>Cookies</h2>
        <p>One cookie keeps you signed in, and one remembers your feed setting. There are no advertising or tracking cookies.</p>
      </section>
      <section>
        <h2>Your choices</h2>
        <p>You can edit your profile, delete your posts, and ask the business that runs {name} for a copy of your data or for your account to be deleted.</p>
      </section>
    </>
  );
}
