"""
Generează fixturile pentru testele de import (Faza 3A). Toate datele sunt fictive.

Rulare (o singură dată, rezultatele sunt în repo):
    pip install reportlab pypdf
    python3 tests/Fixtures/imports/generate.py

Fișiere generate:
    linkedin-export.zip       arhiva „Get a copy of your data” (CSV-urile din linkedin/)
    linkedin-profile.pdf      PDF-ul „Save to PDF” al unui profil LinkedIn (structura reală: bara laterală, apoi profilul)
    europass.pdf              PDF Europass cu XML-ul SkillsPassport v3 atașat (import exact)
    europass-candidate.pdf    PDF Europass (editorul nou) cu XML-ul „Candidate” atașat
    generic-ro.pdf            CV obișnuit în română
    generic-ru.pdf            CV obișnuit în rusă
    scanned.pdf               PDF fără text (doar o imagine)
    too-many-pages.pdf        11 pagini (peste limita de 10)
"""

import io
import os
import zipfile

from pypdf import PdfReader, PdfWriter
from reportlab.lib.pagesizes import A4
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfgen import canvas

HERE = os.path.dirname(os.path.abspath(__file__))
FONT = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
FONT_BOLD = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"

pdfmetrics.registerFont(TTFont("DejaVu", FONT))
pdfmetrics.registerFont(TTFont("DejaVu-Bold", FONT_BOLD))


def text_pdf(lines, path=None):
    """Scrie liniile (text sau (text, bold)) pe pagini A4, cu salt de pagină automat."""
    buffer = io.BytesIO()
    pdf = canvas.Canvas(buffer, pagesize=A4)
    pdf.setTitle("CV")
    y = 800
    for line in lines:
        bold = isinstance(line, tuple)
        text = line[0] if bold else line
        if y < 60:
            pdf.showPage()
            y = 800
        pdf.setFont("DejaVu-Bold" if bold else "DejaVu", 12 if bold else 10)
        if text:
            pdf.drawString(50, y, text)
        y -= 16 if text else 8
    pdf.save()
    data = buffer.getvalue()
    if path:
        with open(path, "wb") as handle:
            handle.write(data)
    return data


def attach(pdf_bytes, name, payload, path):
    reader = PdfReader(io.BytesIO(pdf_bytes))
    writer = PdfWriter()
    writer.append(reader)
    writer.add_attachment(name, payload)
    with open(path, "wb") as handle:
        writer.write(handle)


def linkedin_zip():
    source = os.path.join(HERE, "linkedin")
    with zipfile.ZipFile(os.path.join(HERE, "linkedin-export.zip"), "w", zipfile.ZIP_DEFLATED) as archive:
        for name in sorted(os.listdir(source)):
            archive.write(os.path.join(source, name), name)


def linkedin_pdf():
    text_pdf([
        ("Contact",),
        "ana.ciobanu@example.com",
        "+373 69 123 456 (Mobile)",
        "www.linkedin.com/in/ana-ciobanu-example (LinkedIn)",
        "ana.example.com (Personal)",
        ("Top Skills",),
        "Laravel",
        "PostgreSQL",
        "Docker",
        ("Languages",),
        "Romanian (Native or Bilingual)",
        "English (Full Professional)",
        "Russian (Professional Working)",
        ("Certifications",),
        "Zend Certified PHP Engineer",
        ("Honors-Awards",),
        "Employee of the year",
        ("Ana Ciobanu",),
        "Senior PHP Developer at Example Soft",
        "Chișinău, Moldova",
        ("Summary",),
        "Backend developer with 8 years of experience in PHP, Laravel and PostgreSQL.",
        "I build REST APIs and internal tools.",
        ("Experience",),
        "Example Soft",
        "Senior PHP Developer",
        "March 2021 - Present (5 years 10 months)",
        "Chișinău, Moldova",
        "Designed REST APIs for 20+ clients.",
        "Led the migration to Laravel 13.",
        "Demo Labs SRL",
        "3 years 9 months",
        "PHP Developer",
        "January 2019 - February 2021 (2 years 2 months)",
        "Bălți, Moldova",
        "Maintained an e-commerce platform.",
        "Junior PHP Developer",
        "June 2017 - December 2018 (1 year 7 months)",
        "Bălți, Moldova",
        ("Education",),
        "Technical University of Moldova",
        "Bachelor's degree, Computer Science · (2013 - 2017)",
        "Page 1 of 1",
    ], os.path.join(HERE, "linkedin-profile.pdf"))


SKILLS_PASSPORT = """<?xml version="1.0" encoding="UTF-8"?>
<SkillsPassport xmlns="http://europass.cedefop.europa.eu/Europass" locale="ro">
  <LearnerInfo>
    <Identification>
      <PersonName><FirstName>Maria</FirstName><Surname>Rusu</Surname></PersonName>
      <ContactInfo>
        <Address><Contact><AddressLine>bd. Ștefan cel Mare 1</AddressLine><Municipality>Chișinău</Municipality><Country><Code>MD</Code><Label>Republica Moldova</Label></Country></Contact></Address>
        <Email><Contact>maria.rusu@example.com</Contact></Email>
        <TelephoneList><Telephone><Contact>+373 60 000 111</Contact></Telephone></TelephoneList>
        <WebsiteList><Website><Contact>https://maria.example.com</Contact></Website></WebsiteList>
      </ContactInfo>
      <Demographics>
        <Birthdate year="1990" month="--05" day="---14"/>
        <NationalityList><Nationality><Label>moldovenească</Label></Nationality></NationalityList>
      </Demographics>
    </Identification>
    <Headline><Type><Label>Poziția dorită</Label></Type><Description><Label>Contabil-șef</Label></Description></Headline>
    <WorkExperienceList>
      <WorkExperience>
        <Period><From year="2018" month="--09"/><Current>true</Current></Period>
        <Position><Label>Contabil-șef</Label></Position>
        <Activities>Raportare financiară&lt;br/&gt;Coordonarea echipei de 4 contabili</Activities>
        <Employer><Name>Exemplu Grup SRL</Name><ContactInfo><Address><Contact><Municipality>Chișinău</Municipality><Country><Label>Moldova</Label></Country></Contact></Address></ContactInfo></Employer>
      </WorkExperience>
      <WorkExperience>
        <Period><From year="2012" month="--02"/><To year="2018" month="--08"/></Period>
        <Position><Label>Contabil</Label></Position>
        <Employer><Name>Demo Audit SA</Name></Employer>
      </WorkExperience>
    </WorkExperienceList>
    <EducationList>
      <Education>
        <Period><From year="2008"/><To year="2012"/></Period>
        <Title>Licență în contabilitate</Title>
        <Activities>Contabilitate și audit</Activities>
        <Organisation><Name>Academia de Studii Economice a Moldovei</Name></Organisation>
      </Education>
    </EducationList>
    <Skills>
      <Linguistic>
        <MotherTongueList><MotherTongue><Description><Code>ro</Code><Label>română</Label></Description></MotherTongue></MotherTongueList>
        <ForeignLanguageList>
          <ForeignLanguage>
            <Description><Code>en</Code><Label>engleză</Label></Description>
            <ProficiencyLevel><Listening>B2</Listening><Reading>C1</Reading><SpokenInteraction>B1</SpokenInteraction><SpokenProduction>B1</SpokenProduction><Writing>B2</Writing></ProficiencyLevel>
          </ForeignLanguage>
        </ForeignLanguageList>
      </Linguistic>
      <Communication><Description>Abilități bune de comunicare</Description></Communication>
      <Computer><Description>1C Contabilitate, Excel avansat</Description></Computer>
      <Driving><Description><Licence>B</Licence></Description></Driving>
    </Skills>
  </LearnerInfo>
</SkillsPassport>
"""

CANDIDATE = """<?xml version="1.0" encoding="UTF-8"?>
<Candidate xmlns="http://www.europass.eu/1.0" xmlns:oa="http://www.openapplications.org/oagis/9" xmlns:eures="http://www.europass_eures.eu/1.0" xmlns:hr="http://www.hr-xml.org/3">
  <CandidateSupplier><PartyID>EWA</PartyID></CandidateSupplier>
  <CandidatePerson>
    <PersonName><oa:GivenName>Elena</oa:GivenName><hr:FamilyName>Popa</hr:FamilyName></PersonName>
    <Communication><ChannelCode>Email</ChannelCode><oa:URI>elena.popa@example.com</oa:URI></Communication>
    <Communication><ChannelCode>MobileTelephone</ChannelCode><oa:DialNumber>+40 700 000 222</oa:DialNumber></Communication>
    <Communication><ChannelCode>Web</ChannelCode><oa:URI>https://elena.example.com</oa:URI></Communication>
    <Communication><Address><oa:CityName>Iași</oa:CityName><CountryCode>ro</CountryCode></Address></Communication>
    <NationalityCode>ro</NationalityCode>
    <BirthDate>1992-11-03</BirthDate>
  </CandidatePerson>
  <CandidateProfile languageCode="en">
    <EmploymentHistory>
      <EmployerHistory>
        <hr:OrganizationName>Sample Logistics</hr:OrganizationName>
        <OrganizationContact><Communication><Address><oa:CityName>Iași</oa:CityName><CountryCode>ro</CountryCode></Address></Communication></OrganizationContact>
        <PositionHistory>
          <PositionTitle typeCode="FREETEXT">Logistics coordinator</PositionTitle>
          <eures:EmploymentPeriod><eures:StartDate><hr:FormattedDateTime>2019-04-01</hr:FormattedDateTime></eures:StartDate><hr:CurrentIndicator>true</hr:CurrentIndicator></eures:EmploymentPeriod>
          <oa:Description>&lt;p&gt;Planned daily routes.&lt;/p&gt;</oa:Description>
        </PositionHistory>
      </EmployerHistory>
    </EmploymentHistory>
    <EducationHistory>
      <EducationOrganizationAttendance>
        <hr:OrganizationName>Alexandru Ioan Cuza University</hr:OrganizationName>
        <AttendancePeriod><StartDate><hr:FormattedDateTime>2011-10-01</hr:FormattedDateTime></StartDate><EndDate><hr:FormattedDateTime>2014-07-01</hr:FormattedDateTime></EndDate></AttendancePeriod>
        <EducationDegree><hr:DegreeName>Bachelor in Economics</hr:DegreeName></EducationDegree>
      </EducationOrganizationAttendance>
    </EducationHistory>
    <PersonQualifications>
      <PersonCompetency>
        <CompetencyID>ro</CompetencyID>
        <hr:TaxonomyID>language</hr:TaxonomyID>
      </PersonCompetency>
      <PersonCompetency>
        <CompetencyID>en</CompetencyID>
        <hr:TaxonomyID>language</hr:TaxonomyID>
        <eures:CompetencyDimension><hr:CompetencyDimensionTypeCode>CEFR-Listening</hr:CompetencyDimensionTypeCode><eures:Score><hr:ScoreText>C1</hr:ScoreText></eures:Score></eures:CompetencyDimension>
        <eures:CompetencyDimension><hr:CompetencyDimensionTypeCode>CEFR-Reading</hr:CompetencyDimensionTypeCode><eures:Score><hr:ScoreText>C1</hr:ScoreText></eures:Score></eures:CompetencyDimension>
        <eures:CompetencyDimension><hr:CompetencyDimensionTypeCode>CEFR-SpokenInteraction</hr:CompetencyDimensionTypeCode><eures:Score><hr:ScoreText>B2</hr:ScoreText></eures:Score></eures:CompetencyDimension>
        <eures:CompetencyDimension><hr:CompetencyDimensionTypeCode>CEFR-SpokenProduction</hr:CompetencyDimensionTypeCode><eures:Score><hr:ScoreText>B2</hr:ScoreText></eures:Score></eures:CompetencyDimension>
        <eures:CompetencyDimension><hr:CompetencyDimensionTypeCode>CEFR-Writing</hr:CompetencyDimensionTypeCode><eures:Score><hr:ScoreText>B2</hr:ScoreText></eures:Score></eures:CompetencyDimension>
      </PersonCompetency>
      <PersonCompetency>
        <hr:CompetencyName>Microsoft Excel</hr:CompetencyName>
        <hr:TaxonomyID>DIGCOMP</hr:TaxonomyID>
      </PersonCompetency>
    </PersonQualifications>
  </CandidateProfile>
</Candidate>
"""


def europass():
    visible = text_pdf([("Europass Curriculum Vitae",), "Maria Rusu", "Contabil-șef", "Text vizibil scurt; datele exacte sunt în XML."])
    attach(visible, "attachment.xml", SKILLS_PASSPORT.encode("utf-8"), os.path.join(HERE, "europass.pdf"))

    visible = text_pdf([("Europass",), "Elena Popa", "Logistics coordinator"])
    attach(visible, "Europass-CV.xml", CANDIDATE.encode("utf-8"), os.path.join(HERE, "europass-candidate.pdf"))


def generic_ro():
    text_pdf([
        ("Ion Popescu",),
        "Inginer DevOps",
        "Email: ion.popescu@example.com | Tel: +373 69 555 444",
        "Chișinău, Republica Moldova",
        "https://github.com/ion-example",
        "",
        ("Despre mine",),
        "Inginer DevOps cu 6 ani de experiență în Linux, Kubernetes și CI/CD.",
        "",
        ("Experiență profesională",),
        "Inginer DevOps — Cloud Exemplu SRL",
        "03.2022 – prezent",
        "Chișinău, Moldova",
        "• Administrarea clusterelor Kubernetes",
        "• Automatizarea livrărilor cu GitLab CI",
        "Administrator de sistem — Rețele Demo SA",
        "09.2018 – 02.2022",
        "Întreținerea a 120 de servere Linux.",
        "",
        ("Educație",),
        "Licență în tehnologii informaționale — Universitatea de Stat din Moldova",
        "2014 – 2018",
        "",
        ("Limbi străine",),
        "Română – limba maternă",
        "Engleză – B2",
        "Rusă – C1",
        "",
        ("Competențe digitale",),
        "Linux, Docker, Kubernetes, Terraform, Ansible",
        "",
        ("Permis de conducere",),
        "B",
    ], os.path.join(HERE, "generic-ro.pdf"))


def generic_ru():
    text_pdf([
        ("Ольга Смирнова",),
        "Менеджер проектов",
        "olga.smirnova@example.com",
        "+7 900 000-00-00",
        "",
        ("О себе",),
        "Руковожу IT-проектами более 7 лет.",
        "",
        ("Опыт работы",),
        "Руководитель проектов — ООО «Пример Софт»",
        "янв. 2020 – настоящее время",
        "Москва, Россия",
        "Управление командой из 12 человек.",
        "Менеджер проектов — АО «Демо»",
        "сентябрь 2016 – декабрь 2019",
        "Запуск трёх мобильных приложений.",
        "",
        ("Образование",),
        "Магистр менеджмента — Высшая школа экономики",
        "2010 – 2016",
        "",
        ("Языки",),
        "Русский — родной",
        "Английский — B2",
        "",
        ("Навыки",),
        "Agile, Scrum, Jira, MS Project",
    ], os.path.join(HERE, "generic-ru.pdf"))


def scanned():
    buffer = io.BytesIO()
    pdf = canvas.Canvas(buffer, pagesize=A4)
    # O „scanare”: doar dreptunghiuri desenate, fără niciun text.
    for index in range(30):
        pdf.rect(50, 780 - index * 22, 300 + (index % 5) * 30, 10, fill=1, stroke=0)
    pdf.save()
    with open(os.path.join(HERE, "scanned.pdf"), "wb") as handle:
        handle.write(buffer.getvalue())


def too_many_pages():
    buffer = io.BytesIO()
    pdf = canvas.Canvas(buffer, pagesize=A4)
    for page in range(11):
        pdf.setFont("Helvetica", 10)
        pdf.drawString(50, 800, f"Page {page + 1}")
        pdf.showPage()
    pdf.save()
    with open(os.path.join(HERE, "too-many-pages.pdf"), "wb") as handle:
        handle.write(buffer.getvalue())


if __name__ == "__main__":
    linkedin_zip()
    linkedin_pdf()
    europass()
    generic_ro()
    generic_ru()
    scanned()
    too_many_pages()
    print("ok")
