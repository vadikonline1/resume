<?php

use App\Imports\Parsers\EuropassXmlParser;

/**
 * XML în formatul „Candidate” al editorului Europass (atașat în PDF). Datele sunt fictive.
 */
function europassCandidate(): string
{
    return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Candidate xmlns="http://www.europass.eu/1.0" xmlns:oa="http://www.openapplications.org/oagis/9" xmlns:eures="http://www.europass_eures.eu/1.0" xmlns:hr="http://www.hr-xml.org/3">
    <CandidatePerson>
        <PersonName>
            <oa:GivenName>Ana</oa:GivenName>
            <hr:FamilyName>Example</hr:FamilyName>
        </PersonName>
        <Communication>
            <ChannelCode>Email</ChannelCode>
            <oa:URI>ana@example.test</oa:URI>
        </Communication>
        <Communication>
            <ChannelCode>Social Media</ChannelCode>
            <UseCode>linkedin</UseCode>
            <oa:URI>https://www.linkedin.com/in/ana-example</oa:URI>
        </Communication>
        <Communication>
            <ChannelCode>InstantMessage</ChannelCode>
            <UseCode>other</UseCode>
            <OtherTitle>Telegram</OtherTitle>
            <oa:URI>https://t.me/ana_example</oa:URI>
        </Communication>
        <Communication>
            <ChannelCode>Telephone</ChannelCode>
            <UseCode>mobile</UseCode>
            <CountryDialing>373</CountryDialing>
            <oa:DialNumber>60000000</oa:DialNumber>
        </Communication>
        <Communication>
            <UseCode>home</UseCode>
            <Address type="home">
                <oa:AddressLine>str. Exemplu 1</oa:AddressLine>
                <oa:CityName>Chisinau</oa:CityName>
                <CountryCode>md</CountryCode>
                <oa:PostalCode>2000</oa:PostalCode>
            </Address>
        </Communication>
        <PrimaryLanguageCode name="FREE_TEXT">Romana</PrimaryLanguageCode>
    </CandidatePerson>
    <CandidateProfile languageCode="en">
        <hr:ExecutiveSummary>&lt;ol&gt;&lt;li data-list="bullet"&gt;&lt;span class="ql-ui"&gt;&lt;/span&gt;Teamwork and communication;&lt;/li&gt;&lt;li data-list="bullet"&gt;&lt;span class="ql-ui"&gt;&lt;/span&gt;Attention to detail;&lt;/li&gt;&lt;/ol&gt;</hr:ExecutiveSummary>
        <EmploymentHistory>
            <EmployerHistory>
                <hr:OrganizationName>Example Company SRL</hr:OrganizationName>
                <OrganizationContact>
                    <Communication>
                        <Address>
                            <oa:CityName>Chisinau</oa:CityName>
                            <CountryCode>md</CountryCode>
                        </Address>
                    </Communication>
                </OrganizationContact>
                <PositionHistory>
                    <PositionTitle typeCode="FREETEXT">System Administrator</PositionTitle>
                    <eures:EmploymentPeriod>
                        <eures:StartDate>
                            <hr:FormattedDateTime>2025-08-25</hr:FormattedDateTime>
                        </eures:StartDate>
                        <hr:CurrentIndicator>true</hr:CurrentIndicator>
                    </eures:EmploymentPeriod>
                    <oa:Description>&lt;ol&gt;&lt;li data-list="bullet"&gt;&lt;span class="ql-ui"&gt;&lt;/span&gt;Installs and maintains servers.&lt;/li&gt;&lt;li data-list="bullet"&gt;&lt;span class="ql-ui"&gt;&lt;/span&gt;Writes &amp;amp; runs backup scripts.&lt;/li&gt;&lt;/ol&gt;</oa:Description>
                </PositionHistory>
                <PositionHistory>
                    <PositionTitle typeCode="FREETEXT">Support Engineer</PositionTitle>
                    <eures:EmploymentPeriod>
                        <eures:StartDate>
                            <hr:FormattedDateTime>2020-02-01</hr:FormattedDateTime>
                        </eures:StartDate>
                        <eures:EndDate>
                            <hr:FormattedDateTime>2025-06-30</hr:FormattedDateTime>
                        </eures:EndDate>
                        <hr:CurrentIndicator>false</hr:CurrentIndicator>
                    </eures:EmploymentPeriod>
                    <oa:Description>Helpdesk and hardware support.</oa:Description>
                </PositionHistory>
            </EmployerHistory>
        </EmploymentHistory>
        <EducationHistory>
            <EducationOrganizationAttendance>
                <hr:OrganizationName>Example University</hr:OrganizationName>
                <OrganizationContact>
                    <Communication>
                        <Address>
                            <oa:CityName>Chisinau</oa:CityName>
                            <CountryCode>md</CountryCode>
                        </Address>
                    </Communication>
                </OrganizationContact>
                <AttendancePeriod>
                    <StartDate>
                        <hr:FormattedDateTime>2015-08-31</hr:FormattedDateTime>
                    </StartDate>
                    <EndDate>
                        <hr:FormattedDateTime>2019-06-05</hr:FormattedDateTime>
                    </EndDate>
                    <Ongoing>false</Ongoing>
                </AttendancePeriod>
                <EducationDegree>
                    <hr:DegreeName>Computer engineering</hr:DegreeName>
                </EducationDegree>
            </EducationOrganizationAttendance>
        </EducationHistory>
        <PersonQualifications>
            <PersonCompetency>
                <CompetencyID schemeName="NORMAL">rus</CompetencyID>
                <hr:TaxonomyID>language</hr:TaxonomyID>
                <eures:CompetencyDimension>
                    <hr:CompetencyDimensionTypeCode>CEF-Understanding-Listening</hr:CompetencyDimensionTypeCode>
                    <eures:Score>
                        <hr:ScoreText>C1</hr:ScoreText>
                    </eures:Score>
                </eures:CompetencyDimension>
                <eures:CompetencyDimension>
                    <hr:CompetencyDimensionTypeCode>CEF-Speaking-Interaction</hr:CompetencyDimensionTypeCode>
                    <eures:Score>
                        <hr:ScoreText>C1</hr:ScoreText>
                    </eures:Score>
                </eures:CompetencyDimension>
            </PersonCompetency>
        </PersonQualifications>
        <Skills>
            <PersonCompetency>
                <hr:TaxonomyID>Digital_Skill</hr:TaxonomyID>
                <hr:CompetencyName>Linux</hr:CompetencyName>
            </PersonCompetency>
            <PersonCompetency>
                <hr:TaxonomyID>Digital_Skill</hr:TaxonomyID>
                <hr:CompetencyName>Active Directory</hr:CompetencyName>
            </PersonCompetency>
        </Skills>
    </CandidateProfile>
    <eures:Licenses>
        <eures:License>
            <hr:LicenseTypeCode>B</hr:LicenseTypeCode>
        </eures:License>
        <eures:License>
            <hr:LicenseTypeCode>AM</hr:LicenseTypeCode>
        </eures:License>
    </eures:Licenses>
</Candidate>
XML;
}

function europassDraft(): array
{
    $draft = (new EuropassXmlParser)->parse(europassCandidate());
    expect($draft)->not->toBeNull();

    return $draft;
}

function section(array $draft, string $type): ?array
{
    foreach ($draft['sections'] as $section) {
        if ($section['type'] === $type) {
            return $section;
        }
    }

    return null;
}

test('the Europass XML fills the contact fields, the address and the headline', function () {
    $personal = europassDraft()['personal'];

    expect($personal)
        ->toMatchArray([
            'first_name' => 'Ana',
            'last_name' => 'Example',
            'headline' => 'System Administrator',
            'email' => 'ana@example.test',
            'phone' => '+373 60000000',
            'address' => 'str. Exemplu 1, 2000',
            'city' => 'Chisinau',
            'country' => 'MD',
        ])
        ->and($personal['links'])->toBe([
            ['url' => 'https://www.linkedin.com/in/ana-example'],
            ['url' => 'https://t.me/ana_example'],
        ]);
});

test('the summary and the bullet descriptions are read as lines, not as markup', function () {
    $draft = europassDraft();

    expect(section($draft, 'summary')['items'][0]['description'])
        ->toBe("• Teamwork and communication;\n• Attention to detail;")
        ->and(section($draft, 'experience')['items'][0])
        ->toMatchArray([
            'title' => 'System Administrator',
            'subtitle' => 'Example Company SRL',
            'location' => 'Chisinau, MD',
            'start' => '2025-08',
            'current' => true,
            'description' => "• Installs and maintains servers.\n• Writes & runs backup scripts.",
        ])
        ->and(section($draft, 'experience')['items'][1])
        ->toMatchArray(['start' => '2020-02', 'end' => '2025-06', 'current' => false, 'description' => 'Helpdesk and hardware support.']);
});

test('the sections keep the Europass order and carry education, languages, skills and licences', function () {
    $draft = europassDraft();

    expect(array_column($draft['sections'], 'type'))
        ->toBe(['summary', 'experience', 'education', 'languages', 'digital_skills', 'driving_licence'])
        ->and(section($draft, 'education')['items'][0])
        ->toMatchArray(['title' => 'Computer engineering', 'subtitle' => 'Example University', 'location' => 'Chisinau, MD', 'start' => '2015-08', 'end' => '2019-06'])
        ->and(array_column(section($draft, 'languages')['items'], 'title'))->toBe(['Romanian', 'Russian'])
        ->and(section($draft, 'languages')['items'][0]['native'])->toBeTrue()
        ->and(section($draft, 'languages')['items'][1]['cefr'])->toBe('C1')
        ->and(array_column(section($draft, 'digital_skills')['items'], 'title'))->toBe(['Linux', 'Active Directory'])
        ->and(section($draft, 'driving_licence')['items'][0]['title'])->toBe('B, AM');
});

test('a Europass XML is found among the PDF attachments by its root element', function () {
    expect(EuropassXmlParser::findXml(['%PDF junk', europassCandidate()]))->toBe(europassCandidate())
        ->and(EuropassXmlParser::findXml(['<html></html>']))->toBeNull();
});
